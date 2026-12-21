@extends('layouts.public')

@section('title', 'Carbon accounting software for consultants — MeNetZero')

@section('content')
<section class="mkt-hero mkt-hero-xl">
    <div class="mkt-container max-w-4xl">
        <div class="mkt-tagline">For sustainability consultants and agencies</div>
        <h1>
            All your clients' carbon data
            <span class="block mkt-text-brand">in one login</span>
        </h1>
        <p class="mkt-lead">
            Record Scope 1, 2 and 3 for every client, use UAE emission factors, and prepare GHG, MOCCAE, IFRS, GRI
            and UAE ESG reports. You review and sign off. The client stays yours.
        </p>
        <div class="flex flex-wrap justify-center gap-3 mt-6">
            <a href="{{ route('consultant.register') }}" class="mkt-btn mkt-btn-primary mkt-btn-lg">Start with one free client</a>
            <a href="{{ route('consultant.login') }}" class="mkt-btn mkt-btn-outline mkt-btn-lg">Sign in</a>
        </div>
        <p class="text-sm text-gray-500 mt-4">
            No card needed. <a href="{{ route('consultant.getting-started') }}" class="mkt-text-brand hover:underline">Read the getting started guide</a>
        </p>
    </div>
</section>

<section class="mkt-section mkt-section-bg">
    <div class="mkt-container">
        <div class="mkt-section-head">
            <h2>What you can do</h2>
        </div>
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-6">
            @foreach([
                ['Keep clients separate', 'Each client has its own workspace, with its own sites, data and reports. Switch between them without signing in again.'],
                ['Enter data faster', 'Upload a utility or fuel bill and we read it for you to check, or import a whole year from Excel.'],
                ['Use UAE factors', 'Electricity uses the factor for the emirate of each site. Every entry keeps the factor it was calculated with.'],
                ['Prepare the reports', 'GHG, MOCCAE, IEQT and Excel on Carbon. ESG adds IFRS S1 and S2, GRI, SASB and the UAE ESG report.'],
                ['See all clients together', 'The dashboard shows total emissions, client places used and what is due for renewal.'],
                ['Work as a team', 'Up to 10 people can share your practice account, and you choose what each person can do.'],
            ] as $item)
                <div class="mkt-feature-card">
                    <h3 class="text-base font-bold text-gray-900 mb-2">{{ $item[0] }}</h3>
                    <p class="text-sm text-gray-600">{{ $item[1] }}</p>
                </div>
            @endforeach
        </div>
    </div>
</section>

<section class="mkt-section" id="pricing">
    <div class="mkt-container">
        <div class="mkt-section-head">
            <h2>Consultant prices</h2>
            <p>You pay less than a company that buys direct. What you charge your client is up to you.</p>
        </div>
        @include('consultant.partials.pack-prices')
        <p class="text-center text-sm text-gray-500 mt-6 max-w-2xl mx-auto">
            Every pack ends on 31 December. If you buy during the year, you pay only for the days left.
            You can hold Carbon and ESG packs together. For Enterprise or an invoice,
            <a href="{{ route('contact') }}" class="mkt-text-brand hover:underline">contact us</a>.
        </p>
    </div>
</section>

<section class="mkt-section mkt-section-bg">
    <div class="mkt-container">
        <div class="mkt-section-head">
            <h2>What each client gets</h2>
        </div>
        <div class="mkt-table-wrap max-w-3xl mx-auto">
            <table class="mkt-table">
                <thead>
                    <tr>
                        <th>For each client</th>
                        <th>Free (1 client)</th>
                        <th>Carbon</th>
                        <th>ESG</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach([
                        ['Sites', '1', '5', '5'],
                        ['Scope 1 and 2', '✓', '✓', '✓'],
                        ['Scope 3', '—', '12 entries per category a year', '12 entries per category a year'],
                        ['Bills read by AI', config('bills.allowances.client_free') . ' to try', number_format(config('bills.allowances.client_carbon')) . ' a year', number_format(config('bills.allowances.client_esg')) . ' a year'],
                        ['Excel import', '—', '✓', '✓'],
                        ['GHG, MOCCAE and Excel reports', 'Watermarked', '✓', '✓'],
                        ['IEQT export', '—', '✓', '✓'],
                        ['IFRS, GRI, SASB and UAE ESG forms', 'Preview', 'Preview', '✓'],
                        ['IFRS, GRI, SASB and UAE ESG reports', '—', '—', '✓'],
                    ] as $row)
                        <tr>
                            @foreach($row as $cell)<td>{{ $cell }}</td>@endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</section>

<section class="mkt-section">
    <div class="mkt-container">
        <div class="mkt-section-head">
            <h2>How it works</h2>
        </div>
        <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-8">
            @foreach([
                ['1', 'Sign up', 'Create your practice account with Google or email.'],
                ['2', 'Add your free client', 'Use a real client or a test company.'],
                ['3', 'Enter and check data', 'Add the sites, enter the bills, and review the totals.'],
                ['4', 'Buy places when ready', 'Pay online in AED. Your places open as soon as the payment clears.'],
            ] as $step)
                <div class="relative">
                    <div class="mkt-step-badge">{{ $step[0] }}</div>
                    <div class="mkt-feature-card" style="padding-top: 3.25rem;">
                        <h3 class="text-xl font-bold text-gray-900 mb-3">{{ $step[1] }}</h3>
                        <p class="text-gray-600 text-sm">{{ $step[2] }}</p>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</section>

<section class="mkt-section mkt-section-bg">
    <div class="mkt-container max-w-3xl">
        <div class="mkt-section-head">
            <h2>Common questions</h2>
        </div>
        <div class="space-y-4">
            @foreach([
                ['Will MeNetZero contact my clients?', 'No. You work in the client\'s workspace yourself, and your client does not need a login.'],
                ['Can I use it for reports on last year?', 'Yes. Set the client\'s reporting year when you add them. For example, a 2027 pack can be used for a 2026 report.'],
                ['Can I add more clients during the year?', 'Yes, one at a time if you like. The price per client depends on how many you hold in total.'],
                ['What happens on 31 December?', 'Your pack ends. Next year\'s packs go on sale ' . \App\Services\ConsultantAgencySubscriptionService::EARLY_PURCHASE_DAYS . ' days before, and you then choose which clients to continue.'],
                ['Does MeNetZero verify the emissions?', 'No. The reports are working papers. You check the data and give the professional sign-off.'],
                ['Do I have to be in the public directory?', 'No, it is optional. If you want to be listed, we check your trade licence and CV first. Your phone and email are never shown.'],
                ['I want this for my own company, not for clients', 'Then the company account is the right one. See the company pricing page.'],
            ] as $faq)
                <details class="mkt-feature-card group" style="padding:1.25rem;">
                    <summary class="font-semibold text-gray-900 cursor-pointer list-none flex justify-between items-center gap-4">
                        {{ $faq[0] }}
                        <span class="text-gray-400 group-open:rotate-180 transition-transform">▼</span>
                    </summary>
                    <p class="text-sm text-gray-600 mt-3 leading-relaxed">{{ $faq[1] }}</p>
                </details>
            @endforeach
        </div>
        @if($consultantCount > 0)
            <p class="text-center text-sm text-gray-500 mt-8">
                <a href="{{ route('consultant-list.index') }}" class="mkt-text-brand hover:underline">See the consultants already listed</a>
            </p>
        @endif
    </div>
</section>

<section class="mkt-section">
    <div class="mkt-container max-w-3xl text-center">
        <h2 class="text-3xl font-bold text-gray-900 mb-4">Try it with one client</h2>
        <p class="text-gray-600 mb-8">It is free, and you can decide about paid places later.</p>
        <div class="flex flex-wrap justify-center gap-3">
            <a href="{{ route('consultant.register') }}" class="mkt-btn mkt-btn-primary mkt-btn-lg">Create consultant account</a>
            <a href="{{ route('contact') }}" class="mkt-btn mkt-btn-outline mkt-btn-lg">Ask us a question</a>
        </div>
    </div>
</section>
@endsection
