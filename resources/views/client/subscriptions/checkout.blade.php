@extends('layouts.app')

@section('title', 'Complete Payment - MenetZero')
@section('page-title', 'Complete Payment')

@section('content')
@php
    $meta = $transaction->metadata ?? [];
    $amountMinor = (int) round(((float) $transaction->amount) * 100);
    // A bill top-up and the EAD Full MRV add-on ride the same checkout as a
    // package; only the words differ.
    $isTopUp = ($meta['transaction_type'] ?? null) === 'bill_top_up';
    $isFullMrv = ($meta['transaction_type'] ?? null) === \App\Services\Ead\EadFullMrvAccess::TRANSACTION_TYPE;
    $chargeFor = ($isTopUp || $isFullMrv) ? $transaction->description : 'Subscription: ' . ($plan->plan_name ?? '');
@endphp
<div class="portal-narrow">
    @if(session('info'))
        <div class="mb-4 rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-800">{{ session('info') }}</div>
    @endif
    {{-- No INR-fallback banner: AED is the only currency a new order can be
         raised in. Transactions predating that change still carry the flag in
         metadata, but they are historical and already paid. --}}
    <div class="bg-white rounded-xl border border-gray-200 p-8 text-center">
        <h1 class="text-2xl font-bold text-gray-900 mb-1">Complete your payment</h1>
        @if($isTopUp)
            <p class="text-gray-600 text-sm mb-6">You're adding <strong>{{ (int) ($meta['bills'] ?? 0) }} bills</strong> to your Smart inputs allowance, valid until your current package term ends.</p>
        @elseif($isFullMrv)
            <p class="text-gray-600 text-sm mb-6">You're adding <strong>EAD Full MRV</strong> (the monitoring plan, sheets 3d1–4J) for one site and calendar year: {{ $transaction->description }}.</p>
        @else
            <p class="text-gray-600 text-sm mb-6">You're subscribing to the <strong>{{ $plan->plan_name ?? 'selected' }}</strong> plan (annual).</p>
        @endif

        @php
            $chargeSymbol = \App\Services\CurrencyService::symbol($transaction->currency);
            $chargeLabel = $chargeSymbol . ' ' . number_format((float) $transaction->amount, 0);
        @endphp
        <div class="bg-gray-50 rounded-lg p-5 mb-6">
            <div class="text-3xl font-extrabold text-gray-900">{{ $chargeLabel }}</div>
            <div class="text-xs text-gray-500 mt-1">{{ $isTopUp ? 'One-off top-up' : ($isFullMrv ? 'One site, one calendar year' : 'Annual plan') }} · billed once via {{ $gateway->label }}</div>
            @if($transaction->currency === 'AED')
                <p class="text-xs text-gray-400 mt-2">Charged in UAE Dirhams (AED).</p>
            @else
                <p class="text-xs text-gray-400 mt-2">Charged in Indian Rupees (INR).</p>
            @endif
        </div>

        <button id="payBtn" class="w-full px-6 py-3 bg-orange-600 text-white rounded-lg hover:bg-orange-700 font-medium">
            Pay {{ $chargeLabel }}
        </button>
        <p class="mt-4 text-xs text-gray-400">
            Payment is processed securely by {{ $gateway->label }}. Don't close this window.
        </p>
        {{-- Stated at the point of payment, not only in the policy page: this is
             the last moment the customer can change their mind, and gateways
             expect the refund position to be visible before the charge. --}}
        <p class="mt-2 text-xs text-gray-500">
            @if($isTopUp)
            Top-up bills are valid until your current package term ends, and are
            @elseif($isFullMrv)
            Full MRV covers this one site for this one calendar year, and is
            @else
            This is an annual package for one reporting year, billed in advance and
            @endif
            <strong>non-refundable</strong> except for a service failure reported within 7 days,
            or a duplicate charge. See our
            <a href="{{ route('refunds') }}" target="_blank" class="underline hover:text-gray-700">Refunds &amp; Cancellations</a> policy.
        </p>
        <a href="{{ $isTopUp ? route('bills.index') : route('subscriptions.upgrade') }}" class="mt-4 inline-block text-sm text-gray-500 hover:text-gray-700">Cancel and go back</a>
    </div>

    @if($gateway->gateway === 'razorpay')
        <form id="razorpayForm" method="POST" action="{{ route('subscriptions.payment.razorpay') }}" class="hidden">
            @csrf
            <input type="hidden" name="transaction_id" value="{{ $transaction->id }}">
            <input type="hidden" name="razorpay_payment_id" id="rzp_payment_id">
            <input type="hidden" name="razorpay_order_id" id="rzp_order_id">
            <input type="hidden" name="razorpay_signature" id="rzp_signature">
        </form>
    @endif
</div>

@if($gateway->gateway === 'razorpay')
<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script>
    (function () {
        var options = {
            key: @json($gateway->key_id),
            amount: @json($amountMinor),
            currency: @json($transaction->currency),
            order_id: @json($meta['razorpay_order_id'] ?? ''),
            name: @json(config('app.name', 'MenetZero')),
            description: @json($chargeFor),
            prefill: {
                name: @json($user->name ?? ''),
                email: @json($user->email ?? '')
            },
            theme: { color: '#ea580c' },
            handler: function (response) {
                document.getElementById('rzp_payment_id').value = response.razorpay_payment_id;
                document.getElementById('rzp_order_id').value = response.razorpay_order_id;
                document.getElementById('rzp_signature').value = response.razorpay_signature;
                document.getElementById('razorpayForm').submit();
            },
            modal: {
                ondismiss: function () { /* user closed the popup; stay on page */ }
            }
        };
        var rzp = new Razorpay(options);
        document.getElementById('payBtn').addEventListener('click', function () { rzp.open(); });
        rzp.open();
    })();
</script>
@endif
@endsection
