@extends('layouts.app')

@section('title', 'Abu Dhabi EAD MRV')
@section('page-title', 'Abu Dhabi EAD Facility MRV')

@php
    $badges = [
        'above' => ['At or above 25,000 t — full MRV', 'bg-red-50 text-red-800 border-red-200'],
        'near' => ['Below, but close', 'bg-amber-50 text-amber-800 border-amber-200'],
        'below' => ['Below threshold', 'bg-emerald-50 text-emerald-800 border-emerald-200'],
        'no_data' => ['No Scope 1 data', 'bg-gray-50 text-gray-700 border-gray-200'],
    ];
@endphp

@section('content')
<div class="w-full">
    @foreach(['success' => 'bg-emerald-50 border-emerald-200 text-emerald-800', 'error' => 'bg-red-50 border-red-200 text-red-800'] as $key => $classes)
        @if(session($key))
            <div class="{{ $classes }} border px-4 py-3 rounded-lg mb-6">{{ session($key) }}</div>
        @endif
    @endforeach
    @if(($errors ?? null)?->any())
        <div class="bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-lg mb-6">
            @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif

    <div class="card mb-6">
        <div class="card-body flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <p class="text-sm text-gray-500">Environment Agency – Abu Dhabi · Facility-Level MRV · one workbook per site</p>
                <h3 class="text-lg font-semibold text-gray-900">{{ $company->name }} — calendar year {{ $year }}</h3>
                <p class="text-xs text-gray-500 mt-1 max-w-3xl">
                    EAD counts Scope 1 CO₂ and CH₄ only, per site, for the calendar year. Sites at or above
                    25,000 tCO₂e must report in full; sites below it complete the guidance tab and sheets 2c1 and 2c2
                    of EAD's workbook, which MENetZero fills for you. Reports are due by 31 March.
                </p>
            </div>
            <form method="GET" action="{{ route('reports.ead') }}">
                <label class="text-xs text-gray-500 block mb-1" for="ead-year">Calendar year</label>
                <select id="ead-year" name="year" onchange="this.form.submit()" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    @foreach($years as $option)
                        <option value="{{ $option }}" @selected((int) $option === $year)>{{ $option }}</option>
                    @endforeach
                </select>
            </form>
        </div>
    </div>

    <div class="card mb-6">
        <div class="card-body">
            <div class="flex flex-col md:flex-row md:items-start md:justify-between gap-4">
                <div>
                    <h4 class="font-semibold text-gray-900">1. EAD's blank template</h4>
                    @if($template)
                        <p class="text-sm text-gray-700 mt-1">
                            Using <strong>{{ $template->original_name }}</strong>, uploaded {{ $template->created_at->format('d M Y') }}
                            @if($template->uploader) by {{ $template->uploader->name }} @endif — checked, layout recognised.
                        </p>
                    @else
                        <p class="text-sm text-amber-800 mt-1">Not uploaded yet. Workbooks can be downloaded once it is.</p>
                    @endif
                    <p class="text-xs text-gray-500 mt-1 max-w-2xl">
                        EAD's MRV Reporting Template is confidential and is not included in MENetZero. Download the blank
                        .xlsx from <a href="https://facilitymrv.ead.ae" target="_blank" rel="noopener" class="text-emerald-700 underline">facilitymrv.ead.ae</a>
                        (or use the copy EAD sent you) and upload it here; we fill your copy and change nothing else in it.
                    </p>
                </div>
                @if($canEdit)
                    <form method="POST" action="{{ route('reports.ead.template') }}" enctype="multipart/form-data" class="flex items-center gap-2 shrink-0">
                        @csrf
                        <input type="file" name="template" accept=".xlsx" required class="text-sm">
                        <button type="submit" class="btn btn-primary">{{ $template ? 'Replace' : 'Upload' }}</button>
                    </form>
                @endif
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <h4 class="font-semibold text-gray-900 mb-3">2. Your Abu Dhabi sites</h4>

            @if($sites->isEmpty())
                <p class="text-sm text-gray-600">
                    No active sites in Abu Dhabi emirate. A location counts when its city is in the emirate
                    (Abu Dhabi, Al Ain, Mussafah, Ruwais, Al Dhafra …), or when the city is blank and the company's emirate is Abu Dhabi.
                </p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-gray-500 border-b border-gray-200">
                                <th class="py-2 pr-4 font-medium">Site</th>
                                <th class="py-2 pr-4 font-medium text-right">Scope 1 CO₂ + CH₄</th>
                                <th class="py-2 pr-4 font-medium text-right">Of 25,000 t</th>
                                <th class="py-2 pr-4 font-medium">Status</th>
                                <th class="py-2 pr-4 font-medium">Details</th>
                                <th class="py-2 font-medium"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($sites as $site)
                                @php
                                    [$label, $classes] = $badges[$site['emissions']['status']];
                                @endphp
                                <tr class="border-b border-gray-100 align-top">
                                    <td class="py-3 pr-4">
                                        <p class="font-medium text-gray-900">{{ $site['facility']->facility_name ?: $site['location']->name }}</p>
                                        <p class="text-xs text-gray-500">{{ $site['location']->name }}{{ $site['location']->city ? ' · ' . $site['location']->city : '' }}</p>
                                    </td>
                                    <td class="py-3 pr-4 text-right tabular-nums">{{ number_format($site['emissions']['total_tonnes'], 2) }} t</td>
                                    <td class="py-3 pr-4 text-right tabular-nums">{{ $site['emissions']['threshold_percent'] }}%</td>
                                    <td class="py-3 pr-4"><span class="inline-block border rounded-full px-2 py-0.5 text-xs {{ $classes }}">{{ $label }}</span></td>
                                    <td class="py-3 pr-4">
                                        @if($site['missing'] === 0)
                                            <span class="text-emerald-700 text-xs">Complete</span>
                                        @else
                                            <span class="text-amber-700 text-xs">{{ $site['missing'] }} required {{ Str::plural('item', $site['missing']) }} missing</span>
                                        @endif
                                    </td>
                                    <td class="py-3 text-right whitespace-nowrap">
                                        <a href="{{ route('reports.ead.facility', ['location' => $site['location']->id, 'year' => $year]) }}" class="btn btn-secondary">Open</a>
                                        @if($template)
                                            <a href="{{ route('reports.ead.download', ['location' => $site['location']->id, 'year' => $year]) }}" class="btn btn-primary">Workbook</a>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="text-xs text-gray-500 mt-3">
                    Electricity, Scope 3, refrigerant (HFC) leakage and N₂O are outside EAD's MRV and are not counted here,
                    so these figures are lower than the site's GHG inventory.
                </p>
            @endif
        </div>
    </div>
</div>
@endsection
