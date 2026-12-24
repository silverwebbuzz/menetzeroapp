<?php

namespace App\Services\Ead;

use App\Models\Company;
use App\Models\EadFullMrvAddOn;
use App\Models\Location;
use App\Models\PaymentGateway;
use App\Models\PaymentTransaction;
use App\Services\ConsultantAgencyEntitlementService;
use App\Services\PaymentService;
use App\Services\SubscriptionService;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Who has the full EAD monitoring plan (sheets 3d1 to 4J) for a site and year.
 *
 * The short declaration comes with every package that has Excel exports. The
 * full MRV is an add-on per site and calendar year (config/ead.php), included
 * in Enterprise. It can always be prepared and saved; what it unlocks is the
 * output. A site at or above 25,000 t cannot be downloaded, sent for approval
 * or opened to a verifier without it, because its report would be incomplete.
 * Below the threshold the workbook carries only the short declaration unless
 * the add-on is held.
 */
class EadFullMrvAccess
{
    public const TRANSACTION_TYPE = 'ead_full_mrv';

    public function __construct(
        private readonly SubscriptionService $subscriptions,
        private readonly ConsultantAgencyEntitlementService $agencies,
    ) {
    }

    public function addOnFor(int $locationId, int $year): ?EadFullMrvAddOn
    {
        return EadFullMrvAddOn::where('location_id', $locationId)->where('year', $year)->first();
    }

    public function includedInPlan(Company $company): bool
    {
        $code = $company->isManagedClient()
            ? $this->agencies->managedClientLimitsPlanCode($company->id)
            : $this->subscriptions->getActiveSubscription($company->id)?->plan?->plan_code;

        return in_array($code, config('ead.full_mrv.included_plan_codes', []), true);
    }

    /** The full MRV sheets may be written into this site's workbook for this year. */
    public function allows(Location $location, int $year): bool
    {
        return $this->addOnFor($location->id, $year) !== null
            || ($location->company && $this->includedInPlan($location->company));
    }

    /** At or above the threshold without the add-on: the report would be incomplete. */
    public function blocksOutputs(Location $location, array $emissions): bool
    {
        return ($emissions['status'] ?? null) === 'above' && !$this->allows($location, (int) $emissions['year']);
    }

    /**
     * What the site pages show about the add-on.
     *
     * @return array{state: string, add_on: ?EadFullMrvAddOn, required: bool, price: int, partner_price: int}
     *   state: included (plan) | held (add-on) | required (above, none) | optional (below, none)
     */
    public function summary(Location $location, array $emissions): array
    {
        $year = (int) $emissions['year'];
        $addOn = $this->addOnFor($location->id, $year);
        $required = ($emissions['status'] ?? null) === 'above';

        $state = match (true) {
            $addOn !== null => 'held',
            $location->company && $this->includedInPlan($location->company) => 'included',
            $required => 'required',
            default => 'optional',
        };

        return [
            'state' => $state,
            'add_on' => $addOn,
            'required' => $required,
            'price' => self::price(),
            'partner_price' => self::partnerPrice(),
        ];
    }

    public static function price(): int
    {
        return (int) config('ead.full_mrv.price_aed');
    }

    public static function partnerPrice(): int
    {
        return (int) config('ead.full_mrv.partner_price_aed');
    }

    /** "The full MRV is needed…" with the price, for refusals and buttons. */
    public static function requiredMessage(bool $managed): string
    {
        return 'This site is at or above 25,000 tCO₂e, so EAD needs the full monitoring plan (sheets 3d1–4J) as well. '
            . ($managed
                ? 'Ask your consultant to add Full MRV for this site and year.'
                : 'Add Full MRV for this site and year (AED ' . number_format(self::price()) . ') to download, send or share it.');
    }

    /**
     * Opens a pending payment for one site and year. The payer is the company
     * itself, or the consultant agency for a managed client.
     *
     * @throws RuntimeException when it cannot be bought now
     */
    public function startPurchase(Company $payer, Location $location, int $year, bool $asConsultant, PaymentService $payments): PaymentTransaction
    {
        if ($this->addOnFor($location->id, $year)) {
            throw new RuntimeException('Full MRV is already added for this site and year.');
        }

        $gateway = PaymentGateway::forGateway('razorpay');
        if (!PaymentGateway::checkoutAvailable() || !$gateway || !$gateway->is_enabled || !$gateway->isConfigured()) {
            throw new RuntimeException('Online payment is not available right now. Email '
                . config('bills.smart_inputs.contact_email') . ' and we will add Full MRV for you.');
        }

        $amount = $asConsultant ? self::partnerPrice() : self::price();
        $site = $location->name;

        $transaction = PaymentTransaction::create([
            'company_id' => $payer->id,
            'transaction_type' => self::TRANSACTION_TYPE,
            'amount' => (float) $amount,
            'currency' => 'AED',
            'status' => 'pending',
            'payment_method' => 'razorpay',
            'description' => "EAD Full MRV (sheets 3d1–4J): {$site}, {$year}",
            'metadata' => [
                'transaction_type' => self::TRANSACTION_TYPE,
                'location_id' => $location->id,
                'client_company_id' => $location->company_id,
                'year' => $year,
                'as_consultant' => $asConsultant,
                'display_currency' => 'AED',
            ],
        ]);

        try {
            $order = $payments->createRazorpayOrder($gateway, $transaction->amount, 'AED', 'txn_' . $transaction->id, [
                'purpose' => self::TRANSACTION_TYPE,
                'company_id' => (string) $payer->id,
            ]);
            $transaction->update(['metadata' => $transaction->metadata + ['razorpay_order_id' => $order['id'] ?? null]]);
        } catch (\Throwable $e) {
            $transaction->update(['status' => 'failed']);

            throw new RuntimeException('Unable to start payment: ' . $e->getMessage(), 0, $e);
        }

        return $transaction;
    }

    /** Idempotent: the browser callback and the webhook can arrive together. */
    public function completeTransaction(PaymentTransaction $transaction, array $gatewayRefs = []): EadFullMrvAddOn
    {
        return DB::transaction(function () use ($transaction, $gatewayRefs) {
            $transaction = PaymentTransaction::whereKey($transaction->id)->lockForUpdate()->firstOrFail();

            $existing = EadFullMrvAddOn::where('payment_transaction_id', $transaction->id)->first();
            if ($existing) {
                return $existing;
            }

            $metadata = array_merge($transaction->metadata ?? [], $gatewayRefs);
            $location = Location::find($metadata['location_id'] ?? null);
            $year = (int) ($metadata['year'] ?? 0);
            if (!$location || $year < 2000) {
                throw new RuntimeException('Transaction is missing the site or year.');
            }

            // Paid twice for the same site and year (two tabs): keep the first
            // add-on and flag the payment for a refund rather than lose it.
            $addOn = $this->addOnFor($location->id, $year);
            if ($addOn) {
                $metadata['duplicate_of_add_on'] = $addOn->id;
            } else {
                $addOn = EadFullMrvAddOn::create([
                    'company_id' => $location->company_id,
                    'location_id' => $location->id,
                    'year' => $year,
                    'amount' => $transaction->amount,
                    'currency' => $transaction->currency,
                    'source' => !empty($metadata['as_consultant']) ? EadFullMrvAddOn::CONSULTANT_PURCHASE : EadFullMrvAddOn::PURCHASE,
                    'paid_by_company_id' => $transaction->company_id,
                    'payment_transaction_id' => $transaction->id,
                    'note' => 'Bought online',
                ]);
            }

            $transaction->update([
                'status' => 'completed',
                'paid_at' => now(),
                'metadata' => $metadata,
            ]);

            return $addOn;
        });
    }

    /** A super admin adds it without payment: a negotiated deal or goodwill. */
    public function grant(Location $location, int $year, ?int $adminId, string $note): EadFullMrvAddOn
    {
        if ($this->addOnFor($location->id, $year)) {
            throw new RuntimeException('This site already has Full MRV for ' . $year . '.');
        }

        return EadFullMrvAddOn::create([
            'company_id' => $location->company_id,
            'location_id' => $location->id,
            'year' => $year,
            'amount' => 0,
            'currency' => 'AED',
            'source' => EadFullMrvAddOn::ADMIN_GRANT,
            'granted_by_admin_id' => $adminId,
            'note' => mb_substr($note, 0, 255),
        ]);
    }
}
