@extends('consultant.layouts.app')

@section('title', 'Plans & Billing')
@section('page-title', 'Plans & Billing')

@section('content')
@php
    $isTrial = $subscription?->isFreeTrial() ?? false;
    $currentUsed = (int) ($slotSummary['used'] ?? 0);
    $currentLimit = $slotSummary['limit'] ?? '—';
@endphp

<div class="w-full max-w-6xl">
    <div class="mb-6">
        <a href="{{ route('consultant.dashboard') }}" class="text-sm text-brand hover:underline">&larr; Dashboard</a>
        <h1 class="text-3xl font-bold text-gray-900 mt-2">Plans &amp; Billing</h1>
        <p class="mt-2 text-gray-600">
            Your current pack, buying client slots, and your invoices.
        </p>
    </div>

    {{-- CURRENT PLAN. The page previously stated only "Current: <plan> ·
         used/limit", with no term dates -- an agency could not tell when its
         capacity lapses, which is the single most important fact on a billing
         page. expires_at was already on the model and simply unused. --}}
    @if($subscription)
        @php
            $expiresAt = $subscription->expires_at;
            $daysLeft = $expiresAt ? (int) now()->startOfDay()->diffInDays($expiresAt, false) : null;
            $isExpired = $daysLeft !== null && $daysLeft < 0;
            $isExpiring = $daysLeft !== null && $daysLeft >= 0 && $daysLeft <= 45;
        @endphp

        <div class="bg-white rounded-xl border {{ $isExpired ? 'border-red-300' : ($isExpiring ? 'border-amber-300' : 'border-gray-200') }} p-5 mb-8">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <div class="text-xs uppercase tracking-wide text-gray-500">Current plan</div>
                    <div class="text-xl font-semibold text-gray-900 mt-1">
                        {{ $subscription->plan?->plan_name ?? 'Plan' }}
                        @if($isTrial)
                            <span class="ml-1 align-middle text-xs font-medium px-2 py-0.5 rounded-full bg-gray-100 text-gray-600">Free trial</span>
                        @endif
                    </div>
                    @if($isTrial)
                        <p class="text-xs text-gray-500 mt-1">1 client, watermarked downloads. Buy slots below for clean exports.</p>
                    @endif
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-4 gap-x-8 gap-y-3 text-sm">
                    <div>
                        <div class="text-gray-500 text-xs">Client slots</div>
                        <div class="font-semibold text-gray-900">{{ $currentUsed }} / {{ $currentLimit }} used</div>
                    </div>
                    <div>
                        <div class="text-gray-500 text-xs">Contract year</div>
                        <div class="font-semibold text-gray-900">{{ $subscription->contract_year ?? $contractYear }}</div>
                    </div>
                    <div>
                        <div class="text-gray-500 text-xs">Term started</div>
                        <div class="font-semibold text-gray-900">{{ $subscription->starts_at?->format('d M Y') ?? '—' }}</div>
                    </div>
                    <div>
                        <div class="text-gray-500 text-xs">{{ $isExpired ? 'Expired' : 'Expires' }}</div>
                        <div class="font-semibold {{ $isExpired ? 'text-red-600' : ($isExpiring ? 'text-amber-700' : 'text-gray-900') }}">
                            {{ $expiresAt?->format('d M Y') ?? '—' }}
                        </div>
                    </div>
                </div>
            </div>

            {{-- With several packs, the card above shows one of them. --}}
            @if(count($slotSummary['buckets'] ?? []) > 1)
                <ul class="mt-4 border-t border-gray-100 pt-3 space-y-1 text-sm text-gray-600">
                    @foreach($slotSummary['buckets'] as $bucket)
                        <li>{{ $bucket['plan_name'] }}: {{ $bucket['used'] }} of {{ $bucket['slot_limit'] }} used, until {{ \Illuminate\Support\Carbon::parse($bucket['expires_at'])->format('d M Y') }}</li>
                    @endforeach
                </ul>
            @endif

            {{-- Renew is offered only inside the 45-day window, because
                 RenewalController::index() redirects away outside it
                 ("Renewal opens within 45 days of a capacity package expiry").
                 A button that lands on a redirect is worse than no button. --}}
            @if($isExpired)
                <div class="mt-4 flex flex-wrap items-center gap-3 text-sm text-red-700 bg-red-50 border border-red-100 rounded-lg px-3 py-2">
                    <span>This pack expired on {{ $expiresAt->format('d M Y') }}.</span>
                    <a href="{{ route('consultant.renewal.index') }}" class="font-semibold underline">Renew now</a>
                </div>
            @elseif($isExpiring)
                <div class="mt-4 flex flex-wrap items-center gap-3 text-sm text-amber-800 bg-amber-50 border border-amber-100 rounded-lg px-3 py-2">
                    <span>Expires in {{ $daysLeft }} {{ \Illuminate\Support\Str::plural('day', $daysLeft) }}.</span>
                    <a href="{{ route('consultant.renewal.index') }}" class="font-semibold underline">Renew now</a>
                </div>
            @endif
        </div>
    @endif

    @if($errors->any())
        <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <ul class="list-disc pl-4">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- SELF-SERVE PURCHASE.

         Totals are computed in Blade from ConsultantAgencyPlanMatrix::SLOT_PRICING
         and recomputed in JS as the quantity changes. The JS figure is a
         PREVIEW only -- processCheckout() re-quotes server-side through
         resolvePackPurchase(), so a tampered form cannot change what is
         charged, and a mid-year purchase is pro-rated there rather than here.

         Enterprise is absent by design: it has no list price, so it is bought
         through the request form below. --}}
    @if ($checkoutAvailable && $buyablePacks->isNotEmpty())
        <div class="mb-8">
            <h2 class="text-lg font-semibold text-gray-900 mb-1">
                {{ $subscription && !$isTrial ? 'Add client slots' : 'Choose a plan' }}
            </h2>
            <p class="text-sm text-gray-600 mb-4">
                One slot is one client. Your first order for a year is at least {{ \App\Data\ConsultantAgencyPlanMatrix::MIN_SLOTS }} clients. After that you can add one at a time, and hold Carbon and ESG together.
            </p>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                @foreach ($buyablePacks as $pack)
                    @php
                        $code = $pack['plan_code'];
                        $planId = $planIds[$code] ?? null;
                        $rates = $slotPricing[$code];
                        $firstYear = $contractYears[0];
                        $minSlots = $yearRules[$firstYear]['min'];
                        $volumeFrom = \App\Data\ConsultantAgencyPlanMatrix::VOLUME_FROM;
                        $rules = collect($yearRules)->map(fn ($rule) => ['min' => $rule['min'], 'held' => $rule['held'][$code]]);
                        $clientList = $pack['client_list_price_aed'] ?? null;
                    @endphp

                    {{-- No row in subscription_plans means the seeder has not run;
                         showing a Buy button that 404s on plan_id would be worse
                         than showing nothing. --}}
                    @if ($planId)
                        <div class="rounded-xl border border-gray-200 bg-white p-5">
                            <h3 class="font-semibold text-gray-900">{{ $pack['plan_name'] }}</h3>
                            <p class="mt-1 text-sm text-gray-600">
                                AED {{ number_format($rates['standard']) }} per client / year, or AED {{ number_format($rates['volume']) }} when you hold {{ $volumeFrom }} or more
                                @if ($clientList)
                                    <span class="text-gray-500">&middot; a company buying direct pays AED {{ number_format($clientList) }}</span>
                                @endif
                            </p>

                            <form action="{{ route('consultant.packs.checkout') }}" method="POST" class="mt-4">
                                @csrf
                                <input type="hidden" name="plan_id" value="{{ $planId }}">

                                <div class="flex items-end gap-3">
                                    <div>
                                        <label for="qty_{{ $code }}" class="block text-xs text-gray-500 mb-1">Slots</label>
                                        <input type="number" id="qty_{{ $code }}" name="quantity"
                                               value="{{ $minSlots }}" min="{{ $minSlots }}" max="500" step="1"
                                               data-standard="{{ $rates['standard'] }}"
                                               data-volume="{{ $rates['volume'] }}"
                                               data-volume-from="{{ $volumeFrom }}"
                                               data-rules="{{ $rules->toJson() }}"
                                               data-year="{{ $firstYear }}"
                                               data-total="total_{{ $code }}"
                                               class="js-slot-qty w-24 border border-gray-300 rounded-lg px-3 py-2 text-sm">
                                    </div>
                                    <div class="flex-1">
                                        <div class="text-xs text-gray-500">Total</div>
                                        <div id="total_{{ $code }}" class="text-lg font-semibold text-gray-900">
                                            {{-- Priced through the same band helper the server quote uses,
                                                 so the figure is right before JS runs and matches what
                                                 processCheckout() re-quotes. --}}
                                            AED {{ number_format(\App\Data\ConsultantAgencyPlanMatrix::slotPriceAed($code, $minSlots, $yearRules[$firstYear]['held'][$code])) }}
                                        </div>
                                    </div>
                                </div>

                                @if (count($contractYears) > 1)
                                    <label for="year_{{ $code }}" class="block text-xs text-gray-500 mt-4 mb-1">Capacity for</label>
                                    <select id="year_{{ $code }}" name="contract_year" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                                        @foreach ($contractYears as $year)
                                            <option value="{{ $year }}">
                                                {{ $year }}: {{ $year > now()->year ? "use it from today until 31 Dec {$year}" : "ends 31 Dec {$year}, you pay only for the days left" }}
                                            </option>
                                        @endforeach
                                    </select>
                                @endif

                                <button type="submit" class="mt-4 w-full py-2.5 bg-brand hover:opacity-90 text-white font-medium rounded-lg text-sm">
                                    Buy now
                                </button>
                            </form>
                        </div>
                    @endif
                @endforeach
            </div>

            <p class="mt-4 text-xs text-gray-500">
                Prices exclude VAT. Every pack ends on 31 December. If you buy during the year you pay only for the
                days left, so the amount at checkout can be lower than the total shown here.
            </p>
            <p class="mt-2 text-xs text-gray-500">
                Abu Dhabi clients: every place includes the EAD workbook for sites below 25,000 t. A site at or above it
                also needs Full MRV (sheets 3d1–4J), added from
                <a href="{{ route('consultant.ead.index') }}" class="underline">Abu Dhabi EAD MRV</a> at the partner price of
                AED {{ number_format(\App\Services\Ead\EadFullMrvAccess::partnerPrice()) }} per site per calendar year.
                It is included on an Enterprise place.
            </p>

            <script>
                // Mirrors ConsultantAgencyPlanMatrix::slotPriceAed(): the rate
                // depends on the slots held for that year after the purchase.
                // This is a PREVIEW -- processCheckout() re-quotes server-side,
                // so a changed value here cannot change what is charged.
                (function () {
                    document.querySelectorAll('.js-slot-qty').forEach(function (el) {
                        var target = document.getElementById(el.dataset.total);
                        var year = el.form.querySelector('[name="contract_year"]');
                        var rules = JSON.parse(el.dataset.rules);

                        function sync() {
                            var rule = rules[year ? year.value : el.dataset.year];
                            el.min = rule.min;

                            var qty = parseInt(el.value, 10);
                            if (isNaN(qty) || qty < rule.min) { qty = rule.min; }

                            var volume = rule.held + qty >= parseInt(el.dataset.volumeFrom, 10);
                            var total = qty * parseInt(volume ? el.dataset.volume : el.dataset.standard, 10);
                            target.textContent = 'AED ' + total.toLocaleString('en-AE');
                        }

                        el.addEventListener('input', sync);
                        if (year) { year.addEventListener('change', sync); }
                        sync();
                    });
                })();
            </script>
        </div>

        <div class="mb-6 border-t border-gray-200 pt-6">
            <h2 class="text-lg font-semibold text-gray-900">Prefer an invoice, or need Enterprise?</h2>
            <p class="text-sm text-gray-600"><a href="{{ route('consultant.support') }}" class="text-brand hover:underline">Send us a message</a> with the package and the number of clients.</p>
        </div>
    @endif

    {{-- Invoices. This sat at the very bottom of the page, below the
         Enterprise request form and the recent-requests table, so an agency
         looking for a receipt for something it had already bought had to
         scroll past two purchase forms to reach it. Buying comes first, then
         what you have already bought. There is no separate consultant billing
         screen, so this page is it.

         Deliberately OUTSIDE the checkout-availability condition: receipts for
         money already paid must not disappear if the gateway is switched off. --}}
    @if(isset($invoices))
        <div class="mb-8">
            <h2 class="text-sm font-semibold text-gray-900 mb-3">Invoices</h2>
            @if($invoices->isEmpty())
                <div class="bg-white rounded-xl border border-gray-200 px-4 py-6 text-sm text-gray-500 text-center">
                    No invoices yet. They appear here after your first purchase, and are emailed to you too.
                </div>
            @else
            <div class="bg-white rounded-xl border border-gray-200 overflow-hidden text-sm">
                <table class="min-w-full divide-y divide-gray-100">
                    <thead class="bg-gray-50 text-left text-xs text-gray-500">
                        <tr>
                            <th class="px-4 py-2">Invoice</th>
                            <th class="px-4 py-2">Date</th>
                            <th class="px-4 py-2">Description</th>
                            <th class="px-4 py-2 text-right">Amount</th>
                            <th class="px-4 py-2"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($invoices as $invoice)
                            <tr>
                                <td class="px-4 py-2 font-medium text-gray-900">{{ $invoice->invoice_number }}</td>
                                <td class="px-4 py-2 text-gray-600">{{ $invoice->issued_at?->format('d M Y') ?? '—' }}</td>
                                <td class="px-4 py-2 text-gray-600">{{ $invoice->description }}</td>
                                <td class="px-4 py-2 text-right">{{ $invoice->currency }} {{ number_format((float) $invoice->total, 2) }}</td>
                                <td class="px-4 py-2 text-right">
                                    <a href="{{ route('consultant.invoices.download', $invoice) }}" class="text-brand hover:underline">Download</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @endif
        </div>
    @endif

</div>
@endsection
