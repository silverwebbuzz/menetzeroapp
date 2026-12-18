@extends('layouts.public')

@section('title', 'Smart inputs: upload a bill, we fill in your carbon data — MENetZero')

@push('styles')
    <meta name="description" content="Upload a DEWA, ADDC, SEWA, district cooling or fuel bill. MENetZero reads every value, puts it under the right GHG scope and calculates the CO2e. You check and approve.">
@endpush

@php
    $perLead = (int) config('bills.smart_inputs.bills_per_lead');
    $contact = config('bills.smart_inputs.contact_email');
    $website = config('bills.smart_inputs.website_url');
@endphp

@section('content')
{{-- Hero --}}
<section class="mkt-hero">
    <div class="mkt-container max-w-4xl">
        <div class="mkt-tagline">Smart inputs · AI bill reading</div>
        <h1>
            Upload a bill.
            <span class="block mkt-text-brand">We fill in your carbon data.</span>
        </h1>
        <p class="mkt-lead mkt-lead-lg">
            Electricity, water, district cooling, gas and fuel bills from across the UAE. MENetZero reads every value,
            puts each line under the right GHG scope and calculates the CO₂e. All you do is check and approve.
        </p>
        <div class="flex flex-wrap justify-center gap-3 mt-8">
            @if ($lead)
                <a href="{{ route('smart-inputs.workspace') }}" class="mkt-btn mkt-btn-primary mkt-btn-lg">Continue to your demo</a>
            @else
                <a href="#try" class="mkt-btn mkt-btn-primary mkt-btn-lg">Try it with your own bill</a>
            @endif
            <a href="#how" class="mkt-btn mkt-btn-outline mkt-btn-lg">See how it works</a>
        </div>
        <p class="text-xs text-gray-400 mt-4">Free · {{ $perLead }} bills · no account or card needed</p>
    </div>
</section>

{{-- How it works --}}
<section id="how" class="mkt-section mkt-section-bg">
    <div class="mkt-container">
        <div class="mkt-section-head">
            <h2>No more typing bills into spreadsheets</h2>
            <p>Three steps, about a minute per bill</p>
        </div>
        <div class="grid md:grid-cols-3 gap-8">
            @foreach ([
                ['01', 'Upload', 'Drop in the PDF from your utility’s email, or take a photo of a paper bill or fuel receipt.'],
                ['02', 'Check', 'Every value is already filled in: account, period, meter readings, kWh, litres, m³, amounts. The scope and CO₂e are worked out for you. Change anything that looks wrong.'],
                ['03', 'Approve', 'One click and the figures are saved under the right scope and site, with the original bill kept as audit evidence.'],
            ] as $step)
                <div class="relative">
                    <div class="mkt-step-badge">{{ $step[0] }}</div>
                    <div class="mkt-feature-card pt-8 h-full">
                        <h3 class="text-xl font-bold text-gray-900 mb-3">{{ $step[1] }}</h3>
                        <p class="text-gray-500 text-sm">{{ $step[2] }}</p>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</section>

{{-- Bills --}}
<section class="mkt-section">
    <div class="mkt-container">
        <div class="mkt-section-head">
            <h2>Bills you can upload</h2>
            <p>PDF or photo. Each line goes to the scope it belongs to.</p>
        </div>
        <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-6">
            @foreach ([
                ['Electricity', 'Scope 2', 'DEWA, ADDC, AADC, SEWA, Etihad WE', 'kWh from meter readings, with the grid factor for your emirate.'],
                ['District cooling', 'Scope 2', 'Empower, Tabreed, Emicool and other providers', 'Ton-hours or kWh of cooling delivered to your building.'],
                ['Fuel', 'Scope 1', 'ADNOC, ENOC, Emarat receipts, fuel cards and diesel delivery notes', 'Litres of diesel or petrol for vehicles and generators.'],
                ['Gas', 'Scope 1', 'LPG cylinders and bulk deliveries, piped gas bills', 'kg, litres or m³ of gas burned on site.'],
            ] as $bill)
                <div class="mkt-feature-card">
                    <div class="flex items-center justify-between mb-3">
                        <h3 class="text-lg font-bold text-gray-900">{{ $bill[0] }}</h3>
                        <span class="mkt-pill whitespace-nowrap shrink-0">{{ $bill[1] }}</span>
                    </div>
                    <p class="text-sm font-medium text-gray-700">{{ $bill[2] }}</p>
                    <p class="text-sm text-gray-500 mt-2">{{ $bill[3] }}</p>
                </div>
            @endforeach
        </div>
        <p class="text-sm text-gray-500 text-center mt-8">
            Water on the same bill is read too, converted to m³ and kept for your GRI 303 water figures.
        </p>
    </div>
</section>

{{-- What is read --}}
<section class="mkt-section mkt-section-bg">
    <div class="mkt-container">
        <div class="grid lg:grid-cols-2 gap-12 items-start">
            <div>
                <h2 class="text-3xl font-bold text-gray-900 mb-4">Everything on the bill, not just the total</h2>
                <p class="text-gray-600 mb-6">The values your auditor will ask for are read and kept with each entry.</p>
                <ul class="space-y-3 text-gray-700">
                    @foreach ([
                        'Supplier, account and premise number, invoice number',
                        'Billing period, read day-first the way UAE bills print it',
                        'Previous and current meter readings, and whether a reading was estimated',
                        'Consumption in the unit printed: kWh, imperial gallons, litres, m³, kg, ton-hours',
                        'Charges, VAT and the bill total',
                        'The emirate, which decides the electricity grid factor',
                    ] as $item)
                        <li class="flex items-start"><span class="mkt-checkmark">✓</span> {{ $item }}</li>
                    @endforeach
                </ul>
            </div>
            <div class="grid sm:grid-cols-2 gap-6">
                @foreach ([
                    ['AI reads, it does not guess', 'The AI only reads what is printed. Anything unclear is flagged for you to check, never filled in.'],
                    ['Recognised emission factors', 'CO₂e comes from the factor library behind your MENetZero inventory: emirate grid factors and DESNZ fuel factors.'],
                    ['You stay in control', 'Nothing is saved until a person approves it. Every value can be corrected first.'],
                    ['Audit trail built in', 'The original bill stays attached to the figures it produced, ready for verification.'],
                ] as $card)
                    <div class="mkt-feature-card">
                        <h3 class="text-base font-bold text-gray-900 mb-2">{{ $card[0] }}</h3>
                        <p class="text-sm text-gray-500">{{ $card[1] }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</section>

{{-- The platform --}}
<section class="mkt-section">
    <div class="mkt-container">
        <div class="mkt-section-head">
            <h2>Part of the MENetZero carbon platform</h2>
            <p>Smart inputs feeds the same inventory you report from</p>
        </div>
        <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-6">
            @foreach ([
                ['Scope 1, 2 and 3', 'A GHG Protocol-aligned inventory for every site, with a dashboard of totals, trends and hotspots.'],
                ['UAE reporting', 'MOCCAE Scope 1 & 2 report PDFs, IEQT export for mrv.ae, and working papers for your audit trail.'],
                ['ESG disclosures', 'Integrated UAE ESG Report, ESG Scorecard, IFRS S1 / S2 and GRI on ESG packages.'],
                ['Sites and teams', 'Track each branch or site separately and invite colleagues with role-based access.'],
            ] as $feature)
                <div class="mkt-feature-card">
                    <h3 class="text-base font-bold text-gray-900 mb-2">{{ $feature[0] }}</h3>
                    <p class="text-sm text-gray-500">{{ $feature[1] }}</p>
                </div>
            @endforeach
        </div>
        <div class="text-center mt-10">
            <a href="{{ $website }}" class="mkt-btn mkt-btn-outline" target="_blank" rel="noopener">Learn more at {{ preg_replace('#^https?://#', '', rtrim($website, '/')) }}</a>
        </div>
    </div>
</section>

{{-- Try it --}}
<section id="try" class="mkt-section mkt-section-bg">
    <div class="mkt-container max-w-2xl">
        @if ($lead)
            <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-8 text-center">
                <h2 class="text-2xl font-bold text-gray-900 mb-2">Welcome back, {{ $lead->name }}</h2>
                <p class="text-gray-500 mb-6">You have {{ $lead->billsLeft() }} of {{ $perLead }} free bills left.</p>
                <a href="{{ route('smart-inputs.workspace') }}" class="mkt-btn mkt-btn-primary mkt-btn-lg">Continue to your demo</a>
            </div>
        @else
            <div class="mkt-section-head" style="margin-bottom:2rem;">
                <h2>Try it with your own bill</h2>
                <p>We’ll email you a 6-digit code. Then upload up to {{ $perLead }} bills and see the result in about a minute.</p>
            </div>
            <form method="POST" action="{{ route('smart-inputs.start') }}" class="bg-white rounded-2xl border border-gray-200 shadow-sm p-8 space-y-4" id="try-form">
                @csrf
                <input type="hidden" name="utm_source" value="{{ request('utm_source') }}">
                <input type="hidden" name="utm_medium" value="{{ request('utm_medium') }}">
                <input type="hidden" name="utm_campaign" value="{{ request('utm_campaign') }}">
                <input type="hidden" name="referrer" id="try-referrer" value="">

                @if ($errors->any())
                    <div class="mkt-alert-error">{{ $errors->first() }}</div>
                @endif

                <div class="grid sm:grid-cols-2 gap-4">
                    <label class="block">
                        <span class="text-sm font-medium text-gray-700">Your name</span>
                        <input type="text" name="name" value="{{ old('name') }}" required maxlength="191" autocomplete="name" class="mkt-form-input mt-1">
                    </label>
                    <label class="block">
                        <span class="text-sm font-medium text-gray-700">Company name</span>
                        <input type="text" name="company_name" value="{{ old('company_name') }}" required maxlength="191" autocomplete="organization" class="mkt-form-input mt-1">
                    </label>
                    <label class="block">
                        <span class="text-sm font-medium text-gray-700">Email</span>
                        <input type="email" name="email" value="{{ old('email') }}" required maxlength="191" autocomplete="email" class="mkt-form-input mt-1">
                        <span class="text-xs text-gray-500">Your code is sent here.</span>
                    </label>
                    <label class="block">
                        <span class="text-sm font-medium text-gray-700">WhatsApp number</span>
                        <input type="tel" name="phone" value="{{ old('phone', '+971 ') }}" required maxlength="32" autocomplete="tel" class="mkt-form-input mt-1">
                        <span class="text-xs text-gray-500">With country code.</span>
                    </label>
                </div>

                <label class="flex items-start gap-2 text-sm text-gray-600">
                    <input type="checkbox" name="consent" value="1" required class="mt-1" @checked(old('consent'))>
                    <span>
                        I agree that MENetZero stores the bills I upload and the details on them, including after I remove them
                        from my list, to show my results and improve bill reading, and may contact me about MENetZero.
                        <a href="{{ route('privacy') }}" class="mkt-text-brand underline" target="_blank">Privacy policy</a>
                    </span>
                </label>

                <button type="submit" class="mkt-btn mkt-btn-primary mkt-btn-block mkt-btn-lg">Send my code</button>
            </form>
        @endif
    </div>
</section>

{{-- FAQ --}}
<section class="mkt-section">
    <div class="mkt-container max-w-3xl">
        <div class="mkt-section-head">
            <h2>Common questions</h2>
        </div>
        <div class="space-y-3">
            @foreach ([
                ['Which bills work best?', 'Utility bills sent as PDF by DEWA, ADDC, AADC, SEWA or Etihad WE read most reliably. Clear photos of fuel receipts and gas delivery notes work too. If a value cannot be read, it is left empty and flagged rather than guessed.'],
                ['Does the demo add anything to an account?', 'No. In the demo, Approve shows you where each figure would be saved in MENetZero. In your own account, approving saves it to the right site and scope.'],
                ['How accurate is it?', 'Printed values are read exactly as shown, and each line shows how confident the reading is. You always see the original next to the figures, and nothing is used until you approve it.'],
                ['What happens to my bills?', 'They are stored privately by MENetZero to show your results and to improve bill reading. They are not shared with other customers.'],
                ['Can I upload more than ' . $perLead . ' bills?', 'Yes. Every MENetZero package includes Smart inputs: ' . \App\Data\CommercialPlanComparison::billAllowanceLabel('client_essential') . ' on Essential, ' . \App\Data\CommercialPlanComparison::billAllowanceLabel('client_carbon') . ' on Carbon, ' . \App\Data\CommercialPlanComparison::billAllowanceLabel('client_esg') . ' on ESG and unlimited on Enterprise. See the pricing page, or email ' . $contact . '.'],
            ] as $faq)
                <details class="mkt-feature-card group">
                    <summary class="cursor-pointer font-semibold text-gray-900">{{ $faq[0] }}</summary>
                    <p class="text-sm text-gray-600 mt-3">{{ $faq[1] }}</p>
                </details>
            @endforeach
        </div>
    </div>
</section>

{{-- Contact --}}
@include('smart-inputs.partials.cta', [
    'eyebrow' => 'Want this for your company?',
    'text' => 'Tell us how many sites and bills you handle each month, and we’ll show you how Smart inputs fits your reporting.',
])
@endsection

@push('scripts')
<script>
    (function () {
        var referrer = document.getElementById('try-referrer');
        if (referrer) referrer.value = document.referrer.slice(0, 250);
        @if ($errors->any())
            document.getElementById('try').scrollIntoView();
        @endif
    })();
</script>
@endpush
