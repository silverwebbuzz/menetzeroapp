<?php

namespace App\Http\Controllers\Consultant\Agency;

use App\Data\ConsultantAgencyPlanMatrix;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Consultant\Agency\Concerns\ResolvesConsultantAgency;
use App\Models\PaymentGateway;
use App\Models\PaymentTransaction;
use App\Models\SubscriptionPlan;
use App\Services\ConsultantAgencyClientService;
use App\Services\ConsultantAgencyPaymentService;
use App\Services\ConsultantAgencySubscriptionService;
use App\Services\PaymentCompletionService;
use App\Services\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class PackCheckoutController extends Controller
{
    use ResolvesConsultantAgency;

    private const CONSULTANT_TX_TYPES = [
        'consultant_agency_pack',
        'consultant_agency_extra_slot',
        'consultant_agency_year_unlock',
        'consultant_agency_renewal',
        \App\Services\Ead\EadFullMrvAccess::TRANSACTION_TYPE,
    ];

    public function __construct(
        protected ConsultantAgencySubscriptionService $consultantSubscriptions,
        protected ConsultantAgencyClientService $managedClients,
        protected ConsultantAgencyPaymentService $checkout,
        protected PaymentService $paymentService,
        protected PaymentCompletionService $paymentCompletion,
    ) {
    }

    public function index()
    {
        $consultantOrg = $this->consultantCompany();
        $subscription = $this->consultantSubscriptions->getActiveSubscription($consultantOrg->id);
        $slotSummary = $this->consultantSubscriptions->slotSummary($consultantOrg->id, $subscription);
        $contractYear = (int) now()->year;
        // Self-serve purchase. Enterprise is filtered out: it has no list price
        // (negotiated per deal), so a Buy-now button there would post a plan
        // resolvePackPurchase() cannot quote. It stays reachable through the
        // request form below the grid.
        $buyablePacks = collect(\App\Data\ConsultantAgencyPlanMatrix::selectablePacks())
            ->filter(fn (array $pack) => isset(
                \App\Data\ConsultantAgencyPlanMatrix::SLOT_PRICING[$pack['plan_code'] ?? '']
            ))
            ->values();

        // Only rows that actually exist in subscription_plans can be bought --
        // the form posts plan_id, not plan_code.
        $planIds = SubscriptionPlan::where('plan_category', 'consultant_agency')
            ->where('is_active', true)
            ->pluck('id', 'plan_code');

        // Invoices issued to this agency. Shown on this page because it is
        // where an agency buys -- there is no separate consultant billing
        // screen, and an invoice the buyer cannot find is not delivered.
        $invoices = \App\Models\Invoice::where('company_id', $consultantOrg->id)
            ->orderByDesc('issued_at')
            ->limit(24)
            ->get();

        $checkoutAvailable = PaymentGateway::checkoutAvailable();
        $contractYears = $this->consultantSubscriptions->purchasableContractYears();
        $slotPricing = \App\Data\ConsultantAgencyPlanMatrix::SLOT_PRICING;

        // Per year on sale: the smallest quantity, and the slots already held
        // at each depth, which decide the rate.
        $yearRules = [];
        foreach ($contractYears as $year) {
            $yearRules[$year] = ['min' => $this->consultantSubscriptions->minimumSlots($consultantOrg->id, $year)];
            foreach (array_keys($slotPricing) as $code) {
                $yearRules[$year]['held'][$code] = $this->consultantSubscriptions->paidSlotsHeld($consultantOrg->id, $year, $code);
            }
        }

        return view('consultant.agency.packs.index', compact(
            'subscription',
            'slotSummary',
            'contractYear',
            'buyablePacks',
            'contractYears',
            'invoices',
            'planIds',
            'checkoutAvailable',
            'yearRules',
            'slotPricing',
        ));
    }

    /**
     * Buy an agency pack (slots at Carbon or ESG depth).
     *
     * Razorpay only, charged in AED. Requires International Payments on the
     * Razorpay account; if AED is rejected the order fails rather than
     * re-pricing into INR -- see ConsultantAgencyPaymentService::start().
     */
    public function processCheckout(Request $request)
    {
        if (!PaymentGateway::checkoutAvailable()) {
            return redirect()->route('consultant.packs.index')
                ->with('error', 'Online payments are not available yet. Agency pack checkout is coming soon.');
        }

        $consultantOrg = $this->consultantCompany();

        $data = $request->validate([
            'plan_id' => 'required|exists:subscription_plans,id',
            'quantity' => 'required|integer|min:1|max:500',
            'contract_year' => ['nullable', 'integer', Rule::in($this->consultantSubscriptions->purchasableContractYears())],
        ]);

        $slots = (int) $data['quantity'];
        $contractYear = (int) ($data['contract_year'] ?? $this->consultantSubscriptions->purchasableContractYears()[0]);

        // Checked here as well as in the form: nothing stops a smaller number
        // being posted.
        $minimum = $this->consultantSubscriptions->minimumSlots($consultantOrg->id, $contractYear);
        if ($slots < $minimum) {
            return back()->withInput()->withErrors(['quantity' => "Your first order for {$contractYear} needs at least {$minimum} clients."]);
        }

        // is_active keeps a retired pack from being sold; an agency already on
        // one keeps it, but nobody new can buy it.
        $plan = SubscriptionPlan::where('id', $data['plan_id'])
            ->where('plan_category', 'consultant_agency')
            ->where('is_active', true)
            ->firstOrFail();

        $chargeCurrency = \App\Services\CurrencyService::displayCurrency();
        $current = $this->consultantSubscriptions->getActiveSubscription($consultantOrg->id);

        try {
            $this->consultantSubscriptions->validatePackChange($consultantOrg, $plan, $current, $slots);
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        $quote = $this->consultantSubscriptions->resolvePackPurchase(
            $consultantOrg,
            $plan,
            $contractYear,
            $chargeCurrency,
            $slots,
        );

        if (!$quote['requires_payment'] || $quote['charge_amount'] <= 0) {
            return back()->with('error', 'This pack is not available for online checkout.');
        }

        return $this->checkout->start(
            $consultantOrg,
            'consultant_agency_pack',
            'razorpay',
            $quote['charge_amount'],
            $quote['charge_currency'],
            'Agency pack: ' . $plan->plan_name . ' x' . $quote['slots'] . ' (' . $quote['contract_year'] . ')',
            [
                'plan_id' => $plan->id,
                'plan_code' => $plan->plan_code,
                'contract_year' => $quote['contract_year'],
                'pro_rata' => $quote['pro_rata'],
                // Read at activation to set slot_limit on the subscription row.
                'slot_limit' => $quote['slots'],
            ],
        );
    }

    /**
     * Add slots to an existing pack. Priced at the depth of that pack,
     * at the rate for the total the agency then holds.
     */
    public function processExtraSlots(Request $request)
    {
        if (!PaymentGateway::checkoutAvailable()) {
            return redirect()->route('consultant.packs.index')
                ->with('error', 'Online payments are not available yet. Extra slot purchases are coming soon.');
        }

        $consultantOrg = $this->consultantCompany();
        $subscription = $this->consultantSubscriptions->getActiveSubscription($consultantOrg->id);

        if (!$subscription) {
            return back()->with('error', 'Purchase an agency pack before adding extra slots.');
        }

        $data = $request->validate([
            'quantity' => 'required|integer|min:1|max:50',
        ]);

        $chargeCurrency = \App\Services\CurrencyService::displayCurrency();

        try {
            $quote = $this->consultantSubscriptions->resolveExtraSlotPurchase(
                $subscription,
                (int) $data['quantity'],
                $chargeCurrency,
            );
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return $this->checkout->start(
            $consultantOrg,
            'consultant_agency_extra_slot',
            'razorpay',
            $quote['charge_amount'],
            $quote['charge_currency'],
            "Extra slots (×{$quote['quantity']}) through 31 Dec {$quote['contract_year']}",
            [
                'consultant_subscription_id' => $subscription->id,
                'quantity' => $quote['quantity'],
                'contract_year' => $quote['contract_year'],
                'pro_rata' => $quote['pro_rata'],
            ],
        );
    }

    public function processYearUnlock(Request $request)
    {
        return redirect()->route('consultant.packs.index')
            ->with('info', 'Self-serve year unlock checkout is unavailable. Contact MENetZero to unlock a reporting year.');
    }

    public function paymentCheckout(int $transaction)
    {
        $consultantOrg = $this->consultantCompany();
        $record = $this->findConsultantTransaction($consultantOrg->id, $transaction);

        if ($record->status !== 'pending') {
            return redirect()->route('consultant.dashboard')
                ->with('info', 'This payment has already been processed.');
        }

        $gateway = PaymentGateway::forGateway($record->payment_method);
        $meta = $record->metadata ?? [];
        $plan = isset($meta['plan_id']) ? SubscriptionPlan::find($meta['plan_id']) : null;

        return view('consultant.agency.packs.checkout', [
            'transaction' => $record,
            'gateway' => $gateway,
            'plan' => $plan,
            'user' => Auth::user(),
        ]);
    }

    public function razorpayCallback(Request $request)
    {
        $consultantOrg = $this->consultantCompany();

        $request->validate([
            'transaction_id' => 'required',
            'razorpay_payment_id' => 'required|string',
            'razorpay_order_id' => 'required|string',
            'razorpay_signature' => 'required|string',
        ]);

        $transaction = $this->findConsultantTransaction($consultantOrg->id, (int) $request->transaction_id);

        $gateway = PaymentGateway::forGateway('razorpay');
        $valid = $gateway && $this->paymentService->verifyRazorpaySignature(
            $gateway,
            $request->razorpay_order_id,
            $request->razorpay_payment_id,
            $request->razorpay_signature
        );

        if (!$valid) {
            $transaction->update(['status' => 'failed']);

            return $this->redirectAfterFailure($transaction);
        }

        return $this->completePaid($transaction, [
            'razorpay_payment_id' => $request->razorpay_payment_id,
            'razorpay_order_id' => $request->razorpay_order_id,
        ]);
    }

    protected function completePaid(PaymentTransaction $transaction, array $gatewayRefs)
    {
        try {
            $this->paymentCompletion->complete($transaction, $gatewayRefs);
        } catch (\Throwable $e) {
            Log::error('Consultant agency payment activation failed', [
                'transaction_id' => $transaction->id,
                'type' => $transaction->transaction_type,
                'error' => $e->getMessage(),
            ]);

            return $this->redirectAfterFailure($transaction)
                ->with('error', 'Payment received but activation failed. Contact support.');
        }

        $message = match ($transaction->transaction_type) {
            'consultant_agency_extra_slot' => 'Extra slots added — you can add more managed clients.',
            'consultant_agency_year_unlock' => 'Reporting year unlocked — full exports are now available for that year.',
            'consultant_agency_renewal' => 'Renewal complete — selected clients are active for the new contract year.',
            \App\Services\Ead\EadFullMrvAccess::TRANSACTION_TYPE => 'Full MRV added — ' . $transaction->description . '.',
            default => (SubscriptionPlan::find($transaction->metadata['plan_id'] ?? null)?->plan_name ?? 'Agency pack')
                . ' is now active — you can add managed clients.',
        };

        if ($transaction->transaction_type === 'consultant_agency_year_unlock') {
            $engagementId = $transaction->metadata['engagement_id'] ?? null;

            if ($engagementId) {
                return redirect()->route('consultant.clients.show', $engagementId)->with('success', $message);
            }
        }

        if ($transaction->transaction_type === \App\Services\Ead\EadFullMrvAccess::TRANSACTION_TYPE) {
            return redirect()->route('consultant.ead.index', ['year' => $transaction->metadata['year'] ?? null])->with('success', $message);
        }

        return redirect()->route('consultant.dashboard')->with('success', $message);
    }

    protected function redirectAfterFailure(PaymentTransaction $transaction)
    {
        if ($transaction->transaction_type === 'consultant_agency_year_unlock') {
            $engagementId = $transaction->metadata['engagement_id'] ?? null;

            if ($engagementId) {
                return redirect()->route('consultant.clients.show', $engagementId);
            }
        }

        if ($transaction->transaction_type === 'consultant_agency_renewal') {
            return redirect()->route('consultant.renewal.index');
        }

        if ($transaction->transaction_type === \App\Services\Ead\EadFullMrvAccess::TRANSACTION_TYPE) {
            return redirect()->route('consultant.ead.index', ['year' => $transaction->metadata['year'] ?? null]);
        }

        return redirect()->route('consultant.packs.index');
    }

    protected function findConsultantTransaction(int $consultantOrgId, int $transactionId): PaymentTransaction
    {
        return PaymentTransaction::where('id', $transactionId)
            ->where('company_id', $consultantOrgId)
            ->whereIn('transaction_type', self::CONSULTANT_TX_TYPES)
            ->firstOrFail();
    }
}
