@extends('consultant.layouts.app')

@section('title', 'Complete Payment')

@section('content')
@php
    $meta = $transaction->metadata ?? [];
    $amountMinor = (int) round(((float) $transaction->amount) * 100);
    $headline = match ($transaction->transaction_type) {
        'consultant_agency_extra_slot' => 'Extra managed clients',
        'consultant_agency_year_unlock' => 'Reporting year unlock',
        'consultant_agency_renewal' => 'Agency pack renewal',
        \App\Services\Ead\EadFullMrvAccess::TRANSACTION_TYPE => 'EAD Full MRV for a client site (partner price)',
        default => 'Agency pack',
    };
@endphp

<div class="portal-narrow">
    <div class="bg-white rounded-xl border border-gray-200 p-8 text-center">
        <h1 class="text-2xl font-bold text-gray-900 mb-1">Complete payment</h1>
        <p class="text-gray-600 text-sm mb-6">{{ $headline }} · {{ $transaction->description }}</p>

        @php
            $chargeSymbol = \App\Services\CurrencyService::symbol($transaction->currency);
            $chargeLabel = $chargeSymbol . ' ' . number_format((float) $transaction->amount, 0);
        @endphp
        <div class="bg-gray-50 rounded-lg p-5 mb-6">
            <div class="text-3xl font-extrabold text-gray-900">{{ $chargeLabel }}</div>
            <div class="text-xs text-gray-500 mt-1">via {{ $gateway->label ?? 'payment gateway' }}</div>
        </div>

        @if($gateway && $gateway->gateway === 'razorpay')
            <button id="payBtn" class="btn btn-primary w-full">
                Pay {{ $chargeLabel }}
            </button>
            {{-- Same notice as the company checkout: the refund position has to
                 be visible before the charge, not only on the policy page. --}}
            <p class="mt-3 text-xs text-gray-500">
                @if($transaction->transaction_type === \App\Services\Ead\EadFullMrvAccess::TRANSACTION_TYPE)
                Full MRV covers one client site for one calendar year and is
                @else
                Capacity is billed in advance for the contract year and is
                @endif
                <strong>non-refundable</strong> except for a service failure reported within 7 days,
                or a duplicate charge. See our
                <a href="{{ route('refunds') }}" target="_blank" class="underline">Refunds &amp; Cancellations</a> policy.
            </p>
            <form id="razorpayForm" method="POST" action="{{ route('consultant.packs.payment.razorpay') }}" class="hidden">
                @csrf
                <input type="hidden" name="transaction_id" value="{{ $transaction->id }}">
                <input type="hidden" name="razorpay_payment_id" id="rzp_payment_id">
                <input type="hidden" name="razorpay_order_id" id="rzp_order_id">
                <input type="hidden" name="razorpay_signature" id="rzp_signature">
            </form>
            <script src="https://checkout.razorpay.com/v1/checkout.js"></script>
            <script>
                document.getElementById('payBtn').onclick = function () {
                    new Razorpay({
                        key: @json($gateway->key_id),
                        amount: @json($amountMinor),
                        currency: @json($transaction->currency),
                        order_id: @json($meta['razorpay_order_id'] ?? ''),
                        name: @json(config('app.name')),
                        description: @json($transaction->description),
                        handler: function (r) {
                            document.getElementById('rzp_payment_id').value = r.razorpay_payment_id;
                            document.getElementById('rzp_order_id').value = r.razorpay_order_id;
                            document.getElementById('rzp_signature').value = r.razorpay_signature;
                            document.getElementById('razorpayForm').submit();
                        }
                    }).open();
                };
            </script>
        @else
            <p class="text-sm text-red-600">Payment session unavailable. Go back and try again.</p>
        @endif

        @php
            $cancelRoute = match ($transaction->transaction_type) {
                'consultant_agency_renewal' => route('consultant.renewal.index'),
                default => route('consultant.packs.index'),
            };
        @endphp
        <a href="{{ $cancelRoute }}" class="mt-4 inline-block text-sm text-gray-500 hover:text-gray-700">Cancel</a>
    </div>
</div>
@endsection
