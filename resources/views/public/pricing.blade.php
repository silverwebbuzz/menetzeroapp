@extends('layouts.public')

@section('title', 'Pricing — ' . ($settings['brand_name'] ?? 'MENetZero'))
{{-- menetzero.com has the page search engines should show; this one stays open for app links and payment gateway review. --}}
@section('robots', 'noindex, follow')

@section('content')
@php
    // See config/portals.php — consultant links hidden, routes still live.
    $showConsultant = config('portals.consultant_public');
    $smartInputs = config('bills.smart_inputs.enabled');
    $columns = \App\Data\CommercialPlanComparison::PLAN_COLUMNS;
    $labels = \App\Data\CommercialPlanComparison::planLabels();
    $highlights = \App\Data\CommercialPlanComparison::cardHighlights();
    $taglines = config('plans-company.plan_taglines', []);
    $popular = collect(\App\Data\SubscriptionPlanMatrix::plans())->filter(fn ($p) => !empty($p['highlight']))->keys()->all();
    $rows = array_merge(
        \App\Data\CommercialPlanComparison::operationsRows(),
        \App\Data\CommercialPlanComparison::downloadRows()
    );
    $topUp = config('bills.top_up');
    $maxBills = collect(config('bills.allowances'))->filter(fn ($n) => $n > 0)->max();
@endphp

<section class="mkt-hero">
    <div class="mkt-container max-w-3xl">
        <div class="mkt-tagline">Self-serve · pay online in AED</div>
        <h1>Pricing</h1>
        <p class="mkt-lead">
            Scope 1 &amp; 2 with submission-ready MOCCAE and GHG exports from AED 499 a year.
            Add Scope 3, more sites or the IFRS, GRI and UAE ESG frameworks as your reporting grows —
            upgrade from inside your account whenever you need to.
        </p>
        <div class="flex flex-wrap justify-center gap-3 mt-8">
            <a href="{{ route('register') }}" class="mkt-btn mkt-btn-primary mkt-btn-lg">Create your company account</a>
            @if($showConsultant)
                <a href="{{ route('consultant.register') }}" class="mkt-btn mkt-btn-outline mkt-btn-lg">Consultant sign up</a>
            @endif
        </div>
        <p class="text-sm text-gray-500 mt-6 max-w-xl mx-auto">
            Already registered?
            <a href="{{ route('login') }}" class="mkt-text-brand hover:underline">{{ $showConsultant ? 'Company sign in' : 'Sign in' }}</a>
            @if($showConsultant)
                ·
                <a href="{{ route('consultant.login') }}" class="mkt-text-brand hover:underline">Consultant sign in</a>
            @endif
            · Questions? <a href="{{ route('contact') }}" class="mkt-text-brand hover:underline">Contact us</a>
        </p>
    </div>
</section>

{{-- Smart inputs: the newest reason to choose a package, so it leads. --}}
<section class="pb-4">
    <div class="mkt-container">
        <div class="relative overflow-hidden rounded-2xl px-6 py-8 md:px-10 md:py-10 text-white" style="background:linear-gradient(120deg,#0f766e 0%,#0d9488 55%,#14b8a6 100%);">
            <div class="pointer-events-none absolute -right-16 -top-16 h-64 w-64 rounded-full bg-white/10"></div>
            <div class="relative grid md:grid-cols-3 gap-6 items-center">
                <div class="md:col-span-2">
                    <span class="inline-block rounded-full bg-white/20 px-3 py-1 text-xs font-semibold uppercase tracking-wider">New · in every package</span>
                    <h2 class="mt-3 text-2xl md:text-3xl font-bold">Smart inputs: upload a bill, we fill in your carbon data</h2>
                    <p class="mt-2 text-teal-50 max-w-2xl">
                        DEWA, ADDC, SEWA, district cooling and fuel bills are read for you, put under the right scope and calculated.
                        You check and approve. Up to {{ number_format($maxBills) }} bills a year included, unlimited on Enterprise.
                    </p>
                </div>
                <div class="flex flex-col gap-3 md:items-end">
                    @if($smartInputs)
                        <a href="{{ route('smart-inputs.index') }}#try" class="inline-flex items-center justify-center gap-2 rounded-full bg-white px-6 py-3 text-sm font-semibold text-teal-800 hover:bg-teal-50">Try it free with your bill →</a>
                        <a href="{{ route('smart-inputs.index') }}" class="text-sm text-teal-50 underline">See how it works</a>
                    @endif
                </div>
            </div>
        </div>
    </div>
</section>

{{-- Packages --}}
<section class="mkt-section">
    <div class="mkt-container">
        <div class="mkt-section-head">
            <h2>Packages</h2>
            <p>Annual prices in AED. Start free with no card, and upgrade from your account when you are ready.</p>
        </div>
        <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-5">
            @foreach($columns as $code)
                @php
                    $plan = $plans[$code] ?? null;
                    $isPopular = in_array($code, $popular, true);
                    $feats = $highlights[$code] ?? [];
                    $smartLine = array_shift($feats);
                @endphp
                <div class="relative flex flex-col rounded-2xl bg-white p-6 {{ $isPopular ? 'border-2 border-teal-600 shadow-lg' : 'border border-gray-200 shadow-sm' }}">
                    @if($isPopular)
                        <span class="absolute -top-3 left-1/2 -translate-x-1/2 whitespace-nowrap rounded-full bg-teal-600 px-3 py-1 text-[11px] font-semibold text-white">RECOMMENDED</span>
                    @endif
                    <h3 class="text-lg font-bold mkt-text-brand">{{ $labels[$code]['name'] ?? $code }}</h3>
                    <p class="mt-1 min-h-[2.5rem] text-xs text-gray-500">{{ $taglines[$code] ?? ($labels[$code]['tagline'] ?? '') }}</p>
                    <div class="mt-4">
                        @if($code === 'client_enterprise' || !$plan)
                            <div class="text-3xl font-extrabold text-gray-900">Custom</div>
                            <div class="text-xs text-gray-500 mt-1">Talk to us</div>
                        @else
                            <div class="text-3xl font-extrabold text-gray-900">{{ \App\Services\CurrencyService::format($plan->price_annual, 'AED') }}</div>
                            <div class="text-xs text-gray-500 mt-1">per year</div>
                        @endif
                    </div>
                    @if($smartLine)
                        <div class="mt-5 flex items-center gap-2 rounded-lg bg-teal-50 px-3 py-2 text-sm font-semibold text-teal-900">
                            <svg class="h-4 w-4 shrink-0 text-teal-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6M7 3h7l5 5v11a2 2 0 01-2 2H7a2 2 0 01-2-2V5a2 2 0 012-2z"/></svg>
                            {{ $smartLine }}
                        </div>
                    @endif
                    <ul class="mt-4 flex-1 space-y-2 text-sm text-gray-600">
                        @foreach($feats as $feat)
                            <li class="flex items-start"><span class="mkt-checkmark">✓</span> {{ $feat }}</li>
                        @endforeach
                    </ul>
                    <div class="mt-6">
                        @if($code === 'client_enterprise')
                            <a href="{{ route('contact') }}" class="mkt-btn mkt-btn-outline mkt-btn-sm mkt-btn-block">Contact sales</a>
                        @else
                            <a href="{{ route('register') }}" class="mkt-btn {{ $isPopular || $code === 'client_essential' ? 'mkt-btn-primary' : 'mkt-btn-outline' }} mkt-btn-sm mkt-btn-block">Get started</a>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
        <div class="mt-8 rounded-xl border border-teal-100 bg-teal-50/60 p-5 text-sm text-teal-950 max-w-3xl mx-auto text-center">
            <strong>Trying it first?</strong> Create an account and enter your Scope 1 &amp; 2 data at no cost — downloads
            are watermarked trial files until you subscribe.
        </div>
    </div>
</section>

{{-- Moved here from the home page: the full comparison belongs next to the prices. --}}
<section class="mkt-section mkt-section-bg">
    <div class="mkt-container">
        <div class="mkt-section-head">
            <h2>Reports &amp; exports by package</h2>
            <p>What each package includes. Upgrade from your account whenever you need more.</p>
        </div>
        <div class="mkt-table-wrap">
            <table class="mkt-table">
                <thead>
                    <tr>
                        <th>Deliverable</th>
                        @foreach($columns as $code)
                            <th>{{ $labels[$code]['name'] ?? $code }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach($rows as $row)
                        @php $hl = !empty($row['highlight']); @endphp
                        <tr @if($hl) style="background:#f0fdfa;" @endif>
                            <td @if($hl) style="font-weight:700;color:#115e59;" @endif>
                                {{ $row['label'] }}
                                @if($hl)<span class="ml-1 rounded-full bg-teal-600 px-2 py-0.5 text-[10px] font-semibold uppercase text-white align-middle">New</span>@endif
                            </td>
                            @foreach($columns as $code)
                                @php $cell = $row['cells'][$code] ?? false; @endphp
                                <td @if($hl) style="font-weight:600;color:#115e59;" @endif>
                                    @if($cell === true)
                                        ✓
                                    @elseif($cell === false)
                                        —
                                    @else
                                        {{ $cell }}
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="text-center text-xs text-gray-400 mt-4 max-w-2xl mx-auto">
            Enterprise is custom (white-label, extended KPIs, implementation) — talk to MENetZero.
            Reports are draft working papers for your compliance workflow.
            @if($showConsultant)
                Third-party verification is available through our
                <a href="{{ route('consultant-list.index') }}" class="mkt-text-brand hover:underline">consultant directory</a>.
            @else
                Third-party verification is available on request — <a href="{{ route('contact') }}" class="mkt-text-brand hover:underline">contact us</a>.
            @endif
        </p>
    </div>
</section>

{{-- Abu Dhabi EAD: the one add-on priced outside the packages --}}
<section class="mkt-section">
    <div class="mkt-container max-w-3xl">
        <div class="mkt-section-head">
            <h2>Abu Dhabi EAD facility MRV</h2>
        </div>
        <div class="space-y-3">
            @foreach([
                ['What is included?', 'Every package fills EAD\'s own MRV workbook for an Abu Dhabi site below 25,000 tCO₂e: the short declaration, which is all EAD asks for below the threshold. Sign-off by email link, the evidence pack and a read-only verifier link come with it.'],
                ['What does a site at or above 25,000 t need?', 'The monitoring plan as well, sheets 3d1 to 4J. That is the Full MRV add-on: AED ' . number_format(\App\Services\Ead\EadFullMrvAccess::price()) . ' per site per calendar year, included in Enterprise. You can prepare it first and add it when you are ready to download, send it for sign-off or share it with a verifier.'],
            ] as $faq)
                <details class="rounded-xl border border-gray-200 bg-white p-5">
                    <summary class="cursor-pointer font-semibold text-gray-900">{{ $faq[0] }}</summary>
                    <p class="text-sm text-gray-600 mt-3">{{ $faq[1] }}</p>
                </details>
            @endforeach
        </div>
    </div>
</section>

{{-- How the bill allowance works --}}
<section class="mkt-section">
    <div class="mkt-container max-w-3xl">
        <div class="mkt-section-head">
            <h2>How the Smart inputs allowance works</h2>
        </div>
        <div class="space-y-3">
            @foreach([
                ['What counts as one bill?', 'One uploaded file that was read successfully: a utility bill, a fuel invoice or a receipt, however many pages it has. A file that could not be read does not count, and uploading the same file again does not count twice.'],
                ['When does it reset?', 'Each subscription year. Unused bills do not carry over to the next year.'],
                ['What if we need more?', 'Add a top-up of ' . number_format($topUp['bills']) . ' bills for AED ' . number_format($topUp['price_aed']) . ', valid for the rest of your subscription year, or move to a bigger package. On Enterprise, bill reading is unlimited under fair use.'],
                ['Is anything saved without us checking it?', 'No. Every bill is shown with the values filled in, and nothing goes into your inventory until someone approves it.'],
            ] as $faq)
                <details class="rounded-xl border border-gray-200 bg-white p-5">
                    <summary class="cursor-pointer font-semibold text-gray-900">{{ $faq[0] }}</summary>
                    <p class="text-sm text-gray-600 mt-3">{{ $faq[1] }}</p>
                </details>
            @endforeach
        </div>
    </div>
</section>
@endsection
