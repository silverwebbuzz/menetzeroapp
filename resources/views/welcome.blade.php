@extends('layouts.public')

@section('title', 'MIDDLE EAST NET Zero - Carbon Emissions Tracking')

@section('content')
@php
    // Consultant sections are hidden while the company packages are the pitch.
    // Routes stay live — the portal is handed out by direct URL. config/portals.php.
    $showConsultant = config('portals.consultant_public');
@endphp
<section class="mkt-hero mkt-hero-xl">
    <div class="mkt-container max-w-4xl">
        <div class="mkt-tagline">For companies · self-serve</div>
        <h1>
            Everything you need to
            <span class="block mkt-text-brand">measure and report your carbon footprint</span>
        </h1>
        <p class="mkt-lead mkt-lead-lg">
            UAE-focused carbon management for businesses that want to track Scope 1 &amp; 2, prepare MOCCAE submissions,
            and publish an integrated UAE ESG Report with IFRS / GRI disclosures — without hiring a consultant to do the data entry.
        </p>
        <p class="text-sm text-gray-500 mt-4 max-w-2xl mx-auto">
            Scope 1 &amp; 2 with submission-ready MOCCAE and GHG exports from AED 499 a year.
            Add Scope 3, more sites or the ESG frameworks whenever you need them — pay online in AED.
        </p>
        <x-payments-notice class="mt-6" />
        <div class="flex flex-wrap justify-center gap-3 mt-6">
            <a href="{{ route('register') }}" class="mkt-btn mkt-btn-primary mkt-btn-lg">Company sign up</a>
            <a href="{{ route('pricing') }}" class="mkt-btn mkt-btn-outline mkt-btn-lg">Explore Free</a>
        </div>
        <p class="text-xs text-gray-400 mt-4">Free for all · Upgrade your package when ready · Google or email registration</p>
    </div>
</section>

<section class="mkt-section mkt-section-bg">
    <div class="mkt-container">
        <div class="mkt-section-head">
            <h2>Why UAE companies choose MeNetZero</h2>
            <p>Built for Middle East SMEs and mid-market organisations — not generic global carbon software</p>
        </div>
        <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-6">
            @foreach([
                ['MOCCAE-ready from day one', 'Generate GHG inventories, MOCCAE Scope 1 & 2 PDFs, and IEQT exports aligned with UAE reporting workflows.'],
                ['Priced for small UAE businesses', 'Essential covers one site\'s Scope 1 & 2 with clean MOCCAE and GHG exports for AED 499 a year. Upgrade when you need Scope 3 or more capacity.'],
                ['UAE ESG on higher packages', 'Build narrative chapters, auto-pull GHG totals, and download the integrated UAE ESG Report PDF plus ESG Scorecard on ESG packages.'],
                ['Human review when you need it', 'Connect with verified UAE consultants from the directory — optional review packs for professional sign-off.'],
            ] as $item)
                <div class="mkt-feature-card">
                    <h3 class="text-base font-bold text-gray-900 mb-2">{{ $item[0] }}</h3>
                    <p class="text-sm text-gray-500">{{ $item[1] }}</p>
                </div>
            @endforeach
        </div>
    </div>
</section>

<section class="mkt-section">
    <div class="mkt-container">
        <div class="mkt-section-head">
            <h2>Complete Scope 1, 2 &amp; 3 coverage</h2>
            <p>Track direct emissions, purchased energy, and value-chain impacts with MENA-specific emission factors</p>
        </div>
        <div class="grid md:grid-cols-3 gap-8">
            <div class="mkt-feature-card">
                <div class="flex items-center mb-4">
                    <div class="mkt-scope-number">1</div>
                    <h3 class="text-xl font-bold text-gray-900">Scope 1</h3>
                </div>
                <p class="mb-6 text-gray-500">Direct emissions from sources you own or control</p>
                <ul class="space-y-3 text-sm text-gray-600">
                    <li class="flex items-start"><span class="mkt-checkmark">✓</span> Company vehicles and fleet fuel</li>
                    <li class="flex items-start"><span class="mkt-checkmark">✓</span> On-site fuel combustion and generators</li>
                    <li class="flex items-start"><span class="mkt-checkmark">✓</span> Refrigerant leaks and fugitive emissions</li>
                    <li class="flex items-start"><span class="mkt-checkmark">✓</span> Quick-input workflows with auto-calculation</li>
                </ul>
            </div>
            <div class="mkt-feature-card">
                <div class="flex items-center mb-4">
                    <div class="mkt-scope-number">2</div>
                    <h3 class="text-xl font-bold text-gray-900">Scope 2</h3>
                </div>
                <p class="mb-6 text-gray-500">Indirect emissions from purchased electricity and energy</p>
                <ul class="space-y-3 text-sm text-gray-600">
                    <li class="flex items-start"><span class="mkt-checkmark">✓</span> Electricity consumption by location</li>
                    <li class="flex items-start"><span class="mkt-checkmark">✓</span> District cooling, steam, and heating</li>
                    <li class="flex items-start"><span class="mkt-checkmark">✓</span> UAE / MENA grid emission factors</li>
                    <li class="flex items-start"><span class="mkt-checkmark">✓</span> Location-based reporting per branch</li>
                </ul>
            </div>
            <div class="mkt-feature-card">
                <div class="flex items-center mb-4">
                    <div class="mkt-scope-number">3</div>
                    <h3 class="text-xl font-bold text-gray-900">Scope 3</h3>
                </div>
                <p class="mb-6 text-gray-500">Value-chain emissions across GHG Protocol categories</p>
                <ul class="space-y-3 text-sm text-gray-600">
                    <li class="flex items-start"><span class="mkt-checkmark">✓</span> Business travel, commuting, and logistics</li>
                    <li class="flex items-start"><span class="mkt-checkmark">✓</span> Purchased goods, waste, and supply chain</li>
                    <li class="flex items-start"><span class="mkt-checkmark">✓</span> Included from the Carbon package, with 12 entries per category a year</li>
                    <li class="flex items-start"><span class="mkt-checkmark">✓</span> Higher Scope 3 intensity available on request</li>
                </ul>
            </div>
        </div>
    </div>
</section>

<section class="mkt-section mkt-section-bg">
    <div class="mkt-container">
        <div class="mkt-section-head">
            <h2>Packages matched to your reporting needs</h2>
            <p>Annual pricing in AED. Start on Free with no card, and upgrade from your account when you are ready</p>
        </div>
        {{-- Cards are built from CommercialPlanComparison::cardHighlights() and
             the plan taglines, the same sources the in-app upgrade page uses,
             so the marketing site cannot drift away from the live catalogue
             again. It previously advertised Scope Basic and Scope Pro / ESG,
             both retired -- visitors were reading names nobody could buy. --}}
        @php
            $mktHighlights = \App\Data\CommercialPlanComparison::cardHighlights();
            $mktLabels = \App\Data\CommercialPlanComparison::planLabels();
            $mktTaglines = config('plans-company.plan_taglines', []);
        @endphp
        <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-5">
            @foreach(\App\Data\CommercialPlanComparison::PLAN_COLUMNS as $code)
                @php
                    $name = $mktLabels[$code]['name'] ?? $code;
                    $tagline = $mktTaglines[$code] ?? ($mktLabels[$code]['tagline'] ?? '');
                    $feats = $mktHighlights[$code] ?? [];
                @endphp
                <div class="mkt-feature-card flex flex-col h-full">
                    <h3 class="text-lg font-bold mkt-text-brand mb-1">{{ $name }}</h3>
                    <p class="text-xs text-gray-500 mb-4">{{ $tagline }}</p>
                    <ul class="space-y-2 text-sm text-gray-600 flex-1 mb-5">
                        @foreach($feats as $feat)
                            <li class="flex items-start"><span class="mkt-checkmark">✓</span> {{ $feat }}</li>
                        @endforeach
                    </ul>
                    @if($code === 'client_essential')
                        <a href="{{ route('register') }}" class="mkt-btn mkt-btn-primary mkt-btn-sm">Get started</a>
                    @elseif($code === 'client_enterprise')
                        <a href="{{ route('contact') }}" class="mkt-btn mkt-btn-outline mkt-btn-sm">Contact sales</a>
                    @else
                        {{-- Checkout is self-serve, so the old "Sign up to request"
                             described a process that no longer exists. --}}
                        <a href="{{ route('register') }}" class="mkt-btn mkt-btn-outline mkt-btn-sm">Sign up to buy</a>
                    @endif
                </div>
            @endforeach
        </div>
        <p class="text-center text-sm text-gray-500 mt-8">
            <a href="{{ route('pricing') }}" class="mkt-text-brand hover:underline">See prices and compare reports &amp; exports by package →</a>
        </p>
    </div>
</section>

<section class="mkt-section">
    <div class="mkt-container">
        <div class="mkt-section-head">
            <h2>Platform capabilities</h2>
            <p>Everything your sustainability, finance, and operations teams need in one workspace</p>
        </div>
        <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-6">
            @foreach([
                ['Emission calculations', ['Automated Scope 1 & 2 from activity data', 'Built-in emission factor library for MENA', 'Dashboard with totals, trends, and hotspots', 'Historical data retention by package']],
                ['UAE & regional compliance', ['GHG Protocol-aligned inventory methodology', 'MOCCAE Scope 1 & 2 report PDFs', 'IEQT export for mrv.ae submission', 'Working papers for your audit trail']],
                ['ESG disclosures', ['Integrated UAE ESG Report PDF (ESG package and above)', 'ESG Scorecard with multi-year KPI tables', 'IFRS S1 / S2 and GRI + content index', 'SASB sector index (optional)', 'Preview on Free and Carbon — export on ESG and Enterprise']],
                ['Data management', ['Manual quick-input for every emission source', 'Bulk CSV / Excel import (Carbon and above)', 'Bulk data export for analysis', 'Document storage per organisation']],
                ['Multi-location & team access', ['Track emissions per branch or site', 'Invite colleagues with role-based access', 'Site and seat limits by package', 'Custom scale on Enterprise']],
                ['Consultant marketplace', ['Browse verified UAE consultants publicly', 'Request introductions from your account', 'Optional review support for professional sign-off', 'Paid packages unlock fuller directory connect']],
            ] as $block)
                <div class="mkt-feature-card">
                    <h3 class="text-lg font-bold text-gray-900 mb-4">{{ $block[0] }}</h3>
                    <ul class="space-y-2 text-sm text-gray-600">
                        @foreach($block[1] as $line)
                            <li class="flex items-start"><span class="mkt-checkmark">✓</span> {{ $line }}</li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>
    </div>
</section>

{{-- Smart inputs. The "Reports & exports by package" table that stood here
     moved to the pricing page, next to the prices it explains. --}}
@if(config('bills.smart_inputs.enabled'))
<section class="mkt-section mkt-section-bg">
    <div class="mkt-container">
        <div class="grid lg:grid-cols-2 gap-12 items-center">
            <div>
                <span class="mkt-tagline">New · Smart inputs</span>
                <h2 class="text-3xl md:text-4xl font-bold text-gray-900 mt-2">Upload a bill. <span class="mkt-text-brand">We fill in your carbon data.</span></h2>
                <p class="text-gray-600 mt-4">
                    Stop typing utility bills into spreadsheets. Upload a DEWA, ADDC, SEWA, district cooling or fuel bill,
                    and MENetZero reads every value, puts each line under the right scope and calculates the CO₂e. You check and approve.
                </p>
                <ul class="mt-6 space-y-2 text-gray-700">
                    <li class="flex items-start"><span class="mkt-checkmark">✓</span> PDF from your utility’s email, or a photo of a paper bill or receipt</li>
                    <li class="flex items-start"><span class="mkt-checkmark">✓</span> Readings, kWh, m³, litres, charges and VAT filled in for you</li>
                    <li class="flex items-start"><span class="mkt-checkmark">✓</span> The original bill kept with the figures as audit evidence</li>
                    <li class="flex items-start"><span class="mkt-checkmark">✓</span> Included in every package, up to {{ number_format(collect(config('bills.allowances'))->max()) }} bills a year</li>
                </ul>
                <div class="flex flex-wrap gap-3 mt-8">
                    <a href="{{ route('smart-inputs.index') }}#try" class="mkt-btn mkt-btn-primary">Try it free with your bill</a>
                    <a href="{{ route('pricing') }}" class="mkt-btn mkt-btn-outline">Bills per package</a>
                </div>
            </div>

            {{-- Illustration: a bill turned into an entry ready to approve. --}}
            <div class="relative">
                <div class="absolute -top-4 -left-4 rounded-xl bg-white border border-gray-200 shadow-sm px-4 py-3 text-xs text-gray-500 hidden sm:block">
                    <span class="font-semibold text-gray-800">dewa-september.pdf</span> · read in 28 s
                </div>
                <div class="rounded-2xl bg-white border border-gray-200 shadow-xl p-6 sm:mt-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-xs uppercase tracking-wide text-gray-400">Example</p>
                            <p class="text-lg font-bold text-gray-900">DEWA · 03 Sep – 02 Oct 2025</p>
                        </div>
                        <span class="rounded-full bg-amber-100 px-3 py-1 text-xs font-medium text-amber-800">Ready to approve</span>
                    </div>
                    <div class="mt-5 space-y-3">
                        <div class="flex items-center gap-3 rounded-xl border border-gray-100 p-3">
                            <span class="rounded-full bg-sky-100 px-2.5 py-0.5 text-xs font-semibold text-sky-800">Scope 2</span>
                            <span class="text-sm text-gray-700 flex-1">Electricity · 1,814 kWh</span>
                            <span class="text-sm font-semibold text-gray-900">695.3 kg CO₂e</span>
                        </div>
                        <div class="flex items-center gap-3 rounded-xl border border-gray-100 p-3">
                            <span class="rounded-full bg-violet-100 px-2.5 py-0.5 text-xs font-semibold text-violet-800">Water</span>
                            <span class="text-sm text-gray-700 flex-1">1,448 IG</span>
                            <span class="text-sm font-semibold text-gray-900">6.58 m³</span>
                        </div>
                    </div>
                    <div class="mt-5 flex items-center justify-between border-t border-gray-100 pt-4">
                        <span class="text-xs text-gray-500">Dubai grid factor 2025 · from the bill’s readings</span>
                        <span class="rounded-full bg-teal-600 px-4 py-1.5 text-xs font-semibold text-white">Approve</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
@endif

@if($showConsultant)
<section class="mkt-section">
    <div class="mkt-container">
        <div class="mkt-section-head">
            <h2>Optional consultant support</h2>
            <p>Software prepares your data — a verified consultant can review, sign off, and add the human trust layer</p>
        </div>
        <div class="max-w-2xl mx-auto mkt-feature-card text-center">
            <p class="text-sm text-gray-600 mb-4">
                Browse verified UAE consultants and request an introduction from your account. Advisory engagement is arranged offline — no public service prices here.
            </p>
            <a href="{{ route('consultant-list.index') }}" class="mkt-btn mkt-btn-primary mkt-btn-sm">Browse consultants</a>
        </div>
    </div>
</section>
@endif

<section class="mkt-section mkt-section-bg">
    <div class="mkt-container">
        <div class="mkt-section-head">
            <h2>Get started in four simple steps</h2>
            <p>From sign-up to your first compliance-ready export</p>
        </div>
        <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-8">
            @foreach([
                ['01', 'Create your account', 'Company sign up with Google or email — add your organisation and first location.'],
                ['02', 'Enter emission data', 'Use quick input or bulk import to capture Scope 1 & 2 activity data across your sites.'],
                ['03', 'Review your dashboard', 'See calculated totals, explore disclosure forms, and identify carbon hotspots.'],
                ['04', 'Export & report', 'Upgrade your package for clean MOCCAE/GHG exports, or an ESG package for UAE ESG Report, Scorecard, IFRS, and GRI deliverables.'],
            ] as $step)
                <div class="relative">
                    <div class="mkt-step-badge">{{ $step[0] }}</div>
                    <div class="mkt-feature-card pt-8">
                        <h3 class="text-xl font-bold text-gray-900 mb-3">{{ $step[1] }}</h3>
                        <p class="text-gray-500 text-sm">{{ $step[2] }}</p>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</section>

@if($showConsultant)
<section class="mkt-section mkt-section-dark">
    <div class="mkt-container">
        <div class="grid md:grid-cols-2 gap-12 items-center">
            <div>
                <span class="mkt-tagline" style="background:rgba(14,165,163,0.2);color:#5eead4;">For sustainability professionals</span>
                <h2 class="text-3xl md:text-4xl font-bold mb-4 text-white">Are you a carbon consultant in the UAE?</h2>
                <p class="text-lg text-slate-300 mb-6">
                    This home page is for <strong class="text-white">companies</strong> tracking their own emissions.
                    If you manage carbon inventories for multiple clients, the consultant portal is built for you —
                    agency workspaces, managed clients, and a verified directory listing.
                </p>
                <ul class="space-y-3 text-slate-300 mb-8 text-sm">
                    <li class="flex items-start gap-2"><span class="text-teal-400 mt-0.5">✓</span> Manage multiple SME workspaces from one login</li>
                    <li class="flex items-start gap-2"><span class="text-teal-400 mt-0.5">✓</span> Preferential entity rates — request after consultant sign-in</li>
                    <li class="flex items-start gap-2"><span class="text-teal-400 mt-0.5">✓</span> Qualified leads from subscribers and public directory visitors</li>
                    <li class="flex items-start gap-2"><span class="text-teal-400 mt-0.5">✓</span> 1 free trial client to get started</li>
                </ul>
                <div class="flex flex-wrap gap-3">
                    <a href="{{ route('consultant.landing') }}" class="mkt-btn mkt-btn-primary">Explore consultant portal</a>
                    <a href="{{ route('consultant-list.index') }}" class="mkt-btn mkt-btn-white-outline">Browse directory</a>
                </div>
            </div>
            <div class="mkt-glass-panel">
                <h3 class="text-xl font-semibold mb-4 text-white">Not sure which portal?</h3>
                <div class="space-y-4 text-sm text-slate-300">
                    <div class="pb-4 border-b border-white/10">
                        <p class="font-semibold text-white mb-1">Company portal — you are here</p>
                        <p>Your organisation tracks its own emissions. Start on Essential, then upgrade as your reporting grows.</p>
                        <a href="{{ route('pricing') }}" class="text-teal-300 hover:underline text-xs mt-2 inline-block">See pricing →</a>
                    </div>
                    <div>
                        <p class="font-semibold text-white mb-1">Consultant portal</p>
                        <p>You run carbon workspaces for multiple client companies. Request entities and directory leads.</p>
                        <a href="{{ route('consultant.register') }}" class="text-teal-300 hover:underline text-xs mt-2 inline-block">Create consultant account →</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
@endif

<section class="mkt-section mkt-section-bg">
    <div class="mkt-container max-w-3xl">
        <div class="mkt-section-head">
            <h2>Common questions</h2>
        </div>
        <div class="space-y-4">
            @foreach([
                ['Can I really start for free?', 'Yes. Free includes Scope 1 & 2 entry and watermarked trial downloads. Scope 3 starts with the Carbon package. Official clean exports unlock after your package is activated.'],
                ['How do I get a paid package?', 'Sign in, open Plans & Billing, choose a package and pay online in AED. It opens as soon as the payment clears.'],
                ['Which package do I need for MOCCAE?', 'Essential covers MOCCAE and GHG reports for one site. Choose Carbon if you also need the IEQT export, Scope 3 or more sites. Free downloads are watermarked trial files, fine for checking numbers but not for submission.'],
                ['What about full UAE ESG / IFRS / GRI?', 'Those sit on ESG packages (and Enterprise for white-label / custom). Choose the package that matches your disclosure needs.'],
                ['Do I need a consultant to use MeNetZero?', 'No. The platform is self-serve for companies. Consultants are optional — for review, sign-off, or if you prefer expert guidance alongside the software.'],
                ['I manage emissions for clients, not my own company', 'Use the consultant portal instead. Explore Free here is for organisations tracking their own footprint. Visit /consultant for agency features.'],
            ] as $faq)
                <details class="mkt-feature-card group" style="padding:1.25rem;">
                    <summary class="font-semibold text-gray-900 cursor-pointer list-none flex justify-between items-center gap-4">
                        {{ $faq[0] }}
                        <span class="text-gray-400 group-open:rotate-180 transition-transform">▼</span>
                    </summary>
                    <p class="text-sm text-gray-500 mt-3 leading-relaxed">{{ $faq[1] }}</p>
                </details>
            @endforeach
        </div>
    </div>
</section>

<section class="mkt-section">
    <div class="mkt-container max-w-3xl text-center">
        <h2 class="text-3xl font-bold text-gray-900 mb-4">Ready to measure your organisation's footprint?</h2>
        <p class="text-gray-500 mb-8">
            Create your company account in minutes and start reporting from AED 499 a year.
        </p>
        <div class="flex flex-wrap justify-center gap-3">
            <a href="{{ route('register') }}" class="mkt-btn mkt-btn-primary mkt-btn-lg">Company sign up</a>
            <a href="{{ route('pricing') }}" class="mkt-btn mkt-btn-outline mkt-btn-lg">Explore Free</a>
            <a href="{{ route('login') }}" class="mkt-btn mkt-btn-outline mkt-btn-lg">Sign in</a>
        </div>
        <p class="mt-8 text-xs text-gray-400 max-w-xl mx-auto">
            Prices are in AED on the pricing page. Reports on Free are watermarked trial working papers.
        </p>
    </div>
</section>
@endsection
