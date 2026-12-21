@extends('layouts.public')

@section('title', 'Getting started for consultants — MeNetZero')

{{-- Sent to consultants as a link or a printed PDF, so it must read well without the site around it. --}}
@push('styles')
<style>
    .cgs { max-width: 760px; margin: 0 auto; padding: 48px 20px 64px; color: #1f2937; line-height: 1.65; }
    .cgs h1 { font-size: 32px; font-weight: 700; line-height: 1.2; color: #111827; margin-bottom: 12px; }
    .cgs h2 { font-size: 21px; font-weight: 700; color: #111827; margin: 36px 0 10px; }
    .cgs p { margin-bottom: 12px; }
    .cgs a { color: #0f766e; text-decoration: underline; }
    .cgs ol.steps { counter-reset: s; list-style: none; padding: 0; }
    .cgs ol.steps > li { counter-increment: s; position: relative; padding: 0 0 18px 46px; break-inside: avoid; }
    .cgs ol.steps > li::before { content: counter(s); position: absolute; left: 0; top: 0; width: 30px; height: 30px; border-radius: 50%; background: #0f766e; color: #fff; font-weight: 600; text-align: center; line-height: 30px; }
    .cgs ol.steps h3 { font-weight: 600; font-size: 17px; color: #111827; }
    .cgs ul { list-style: disc; padding-left: 20px; }
    .cgs li { margin-bottom: 5px; }
    .cgs .mkt-table-wrap { margin: 14px 0; }
    @media print {
        body > :not(main) { display: none !important; }
        .cgs { padding: 0; max-width: none; font-size: 12.5px; line-height: 1.5; }
        .cgs h1 { font-size: 26px; }
        .cgs h2 { font-size: 17px; margin: 18px 0 6px; break-after: avoid; }
        .cgs p { margin-bottom: 6px; }
        .cgs ol.steps > li { padding-bottom: 6px; }
        .cgs ol.steps h3 { font-size: 14px; }
        .cgs .mkt-table th, .cgs .mkt-table td { padding: 6px 12px; font-size: 12.5px; }
        .cgs .mkt-table-wrap { break-inside: avoid; }
        @page { size: A4; margin: 16mm; }
    }
</style>
@endpush

@section('content')
<article class="cgs">
    <h1>Getting started for consultants</h1>
    <p>
        MeNetZero is carbon accounting software for the UAE. This guide takes you from sign-up to your client's first
        report. You can do all of it with one free client before you pay anything.
    </p>

    <h2>Before you start</h2>
    <p>Have these ready for one client:</p>
    <ul>
        <li>Company name, emirate and sector</li>
        <li>The year you are reporting on</li>
        <li>One site, with its number of staff</li>
        <li>A few electricity, cooling or fuel bills</li>
    </ul>

    <h2>Your first client in 7 steps</h2>
    <ol class="steps">
        <li>
            <h3>Create your account</h3>
            <p>Go to <a href="{{ route('consultant.register') }}">{{ preg_replace('#^https?://#', '', route('consultant.register')) }}</a>. Use Google or your email. Then add your practice details.</p>
        </li>
        <li>
            <h3>Add the client</h3>
            <p>Open <strong>Managed clients</strong> and click <strong>Add client</strong>. Fill in the country and emirate. Set the <strong>Primary Reporting Year</strong> to the year of the report, not the year you are working in. For a 2026 report prepared in 2027, enter 2026.</p>
        </li>
        <li>
            <h3>Enter the client's workspace</h3>
            <p>Open <strong>Workspaces</strong> and choose the client. The bar at the top shows which client you are in. Everything you save now belongs to that client.</p>
        </li>
        <li>
            <h3>Add the site</h3>
            <p>Under <strong>Locations</strong>, enter the site with its correct city. The city decides which emirate's electricity factor is used. Then choose the emission sources that apply to the site.</p>
        </li>
        <li>
            <h3>Enter the data</h3>
            <p>Type in the quantity from each bill, such as kWh, ton-hours or litres. Do not use the AED amount. You can also upload a bill and let us read it, then check it before you save.</p>
        </li>
        <li>
            <h3>Check the totals</h3>
            <p>Open <strong>GHG inventory</strong>. Look for missing months, a site with no data, and any figure that is far bigger than the rest.</p>
        </li>
        <li>
            <h3>Download the report</h3>
            <p>On the free client, reports carry a watermark. Use them to see the format and check the numbers. A Carbon or ESG place removes the watermark.</p>
        </li>
    </ol>

    <h2>Free, Carbon or ESG?</h2>
    <ul>
        <li><strong>Free:</strong> one client, one site, Scope 1 and 2, watermarked reports.</li>
        <li><strong>Carbon:</strong> up to 5 sites, Scope 1, 2 and 3, Excel import, and clean GHG, MOCCAE, IEQT and Excel reports.</li>
        <li><strong>ESG:</strong> everything in Carbon, plus IFRS S1 and S2, GRI, SASB and UAE ESG reports.</li>
    </ul>

    <h2>What it costs</h2>
    @include('consultant.partials.pack-prices')
    <ul>
        <li>You pay MeNetZero, and you set the price for your own client.</li>
        <li>After your first order you can add one client at a time.</li>
        <li>Pay online under <strong>Plans &amp; Billing</strong>. The places open as soon as the payment clears.</li>
        <li>Every pack ends on 31 December. If you buy during the year, you pay only for the days left.</li>
        <li>From mid-November you can buy next year's pack and start using it straight away.</li>
        <li>You can hold Carbon and ESG packs together.</li>
    </ul>

    <h2>What stays your job</h2>
    <p>MeNetZero does the calculation and prepares the report. You check the data, explain any estimates and give the professional sign-off. We do not verify emissions, and we do not contact your clients.</p>

    <h2>Need help?</h2>
    <p>Write to <a href="mailto:help@menetzero.com">help@menetzero.com</a>. When you are signed in, <strong>Help &amp; guide</strong> explains every screen.</p>
</article>
@endsection
