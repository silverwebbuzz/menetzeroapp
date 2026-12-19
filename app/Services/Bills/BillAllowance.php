<?php

namespace App\Services\Bills;

use App\Data\ConsultantAgencyPlanMatrix;
use App\Models\BillTopUp;
use App\Models\BillUpload;
use App\Models\Company;
use App\Models\PaymentTransaction;
use App\Services\ConsultantAgencyEntitlementService;
use App\Services\SubscriptionService;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * How many bills a company may have read, and how many it has used.
 *
 * The allowance per package is config('bills.allowances'), the same figures
 * the pricing pages print. It runs per subscription term: bills read since
 * the term started count, and a renewal starts the count again. A prorated
 * upgrade keeps the term, so bills already read still count. A company without a paid term gets the Free
 * allowance once, not once a year, which is what "3 bills to try" promises.
 *
 * Top-up packs add to the allowance until the end of the term they were
 * bought in, even if an upgrade starts a new term before then.
 */
class BillAllowance
{
    public const UNLIMITED = -1;

    public function __construct(
        private readonly SubscriptionService $subscriptions,
        private readonly ConsultantAgencyEntitlementService $agencies,
    ) {
    }

    /**
     * @return array{
     *   plan_code: string, included: int, top_up: int, used: int,
     *   remaining: ?int, unlimited: bool, term_start: ?CarbonInterface,
     *   term_end: ?CarbonInterface, per_term: bool, managed: bool, can_buy_top_up: bool
     * }
     */
    public function forCompany(Company $company): array
    {
        [$planCode, $termStart, $termEnd, $managed] = $this->term($company);

        $included = $this->includedFor($planCode);
        $unlimited = $included === self::UNLIMITED;

        $used = BillUpload::where('company_id', $company->id)
            ->countsTowardsAllowance()
            ->when($termStart, fn ($q) => $q->where('created_at', '>=', $termStart))
            ->count();

        // By expiry, not by term: if the term is replaced early, a pack bought
        // before that must still last to the date it was sold with.
        $topUp = $unlimited ? 0 : (int) BillTopUp::where('company_id', $company->id)
            ->unexpired()
            ->sum('bills');

        $perTerm = $termStart !== null;

        return [
            'plan_code' => $planCode,
            'included' => $included,
            'top_up' => $topUp,
            'used' => $used,
            'remaining' => $unlimited ? null : max(0, $included + $topUp - $used),
            'unlimited' => $unlimited,
            'term_start' => $termStart,
            'term_end' => $termEnd,
            'per_term' => $perTerm,
            'managed' => $managed,
            // Packs are tied to a paid term the company pays for itself; an
            // agency's client goes through its consultant.
            'can_buy_top_up' => !$unlimited && !$managed && $perTerm && $termEnd !== null,
        ];
    }

    /**
     * Run $create only if the company has a bill left, with the company row
     * locked so two uploads at once cannot both take the last bill.
     *
     * @template T
     * @param  callable(): T  $create
     * @return T
     */
    public function spend(Company $company, callable $create): mixed
    {
        return DB::transaction(function () use ($company, $create) {
            Company::whereKey($company->id)->lockForUpdate()->first();

            $allowance = $this->forCompany($company);
            if (!$allowance['unlimited'] && $allowance['remaining'] <= 0) {
                throw ValidationException::withMessages(['bill' => $this->exhaustedMessage($allowance)]);
            }

            return $create();
        });
    }

    public function exhaustedMessage(array $allowance): string
    {
        if (!$allowance['per_term']) {
            return "You have used the {$allowance['included']} free bills on the Free package. Upgrade to keep uploading bills.";
        }

        $total = $allowance['included'] + $allowance['top_up'];
        $until = $allowance['term_end']?->format('d M Y');

        return $allowance['managed']
            ? "This workspace has used its {$total} bills for this term. Ask your consultant to add more."
            : "You have used all {$total} bills for this subscription term" . ($until ? " (until {$until})" : '') . '. Buy a top-up or upgrade your package to read more.';
    }

    /** Bills included in a package; unknown codes get the Free allowance rather than unlimited. */
    public function includedFor(string $planCode): int
    {
        $allowances = config('bills.allowances', []);
        $clientCode = ConsultantAgencyPlanMatrix::CONSULTANT_DEPTH_TO_CLIENT[$planCode] ?? $planCode;

        return (int) ($allowances[$planCode] ?? $allowances[$clientCode] ?? $allowances['client_free'] ?? 0);
    }

    /** A paid top-up: add the pack. Safe to call twice for the same payment. */
    public function completeTopUpTransaction(PaymentTransaction $transaction, array $gatewayRefs = []): BillTopUp
    {
        return DB::transaction(function () use ($transaction, $gatewayRefs) {
            // The browser callback and the webhook can arrive together.
            $transaction = PaymentTransaction::whereKey($transaction->id)->lockForUpdate()->firstOrFail();

            $existing = BillTopUp::where('payment_transaction_id', $transaction->id)->first();
            if ($existing) {
                return $existing;
            }

            $metadata = array_merge($transaction->metadata ?? [], $gatewayRefs);
            $bills = (int) ($metadata['bills'] ?? 0);
            if ($bills <= 0) {
                throw new \RuntimeException('Transaction is missing the number of bills.');
            }

            // Valid to the end of the term it was bought in. Worked out now
            // rather than at checkout, in case the term changed while paying.
            $company = Company::findOrFail($transaction->company_id);
            [, , $termEnd] = $this->term($company);

            $topUp = BillTopUp::create([
                'company_id' => $company->id,
                'bills' => $bills,
                'amount' => $transaction->amount,
                'currency' => $transaction->currency,
                'payment_transaction_id' => $transaction->id,
                'expires_at' => $termEnd,
                'note' => 'Bought online',
            ]);

            $transaction->update([
                'status' => 'completed',
                'subscription_id' => $this->subscriptions->getActiveSubscription($company->id)?->id,
                'paid_at' => now(),
                'metadata' => $metadata,
            ]);

            return $topUp;
        });
    }

    /**
     * The package whose allowance applies, and the term it is counted over
     * (no start means the Free allowance, counted once).
     *
     * @return array{0: string, 1: ?CarbonInterface, 2: ?CarbonInterface, 3: bool}
     */
    private function term(Company $company): array
    {
        if ($company->isManagedClient()) {
            $code = $this->agencies->managedClientLimitsPlanCode($company->id);
            $subscription = $this->agencies->getActiveEngagement($company->id)?->subscription;

            if ($code === 'client_free' || !$subscription?->starts_at) {
                return [$code, null, null, true];
            }

            return [$code, $subscription->starts_at->startOfDay(), $subscription->expires_at?->endOfDay(), true];
        }

        $subscription = $this->subscriptions->getActiveSubscription($company->id);
        $code = $subscription?->plan?->plan_code ?? 'client_free';

        if ($code === 'client_free' || !$subscription?->started_at) {
            return ['client_free', null, null, false];
        }

        return [$code, $subscription->started_at, $subscription->expires_at, false];
    }
}
