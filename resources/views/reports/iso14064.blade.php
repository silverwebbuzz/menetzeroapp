@extends('layouts.app')

@section('title', 'ISO 14064-1 Report')
@section('page-title', 'ISO 14064-1 GHG Report')

@push('styles')
    <style>
        .iso-report h2 { font-size: 1rem; font-weight: 600; color: #065f46; border-bottom: 1px solid #d1fae5; padding-bottom: .35rem; margin: 1.75rem 0 .75rem; }
        .iso-report h2:first-child { margin-top: 0; }
        .iso-report p { font-size: .875rem; color: #374151; margin: .35rem 0 .6rem; }
        .iso-report table { width: 100%; border-collapse: collapse; margin: .5rem 0 .75rem; font-size: .875rem; }
        .iso-report .iso-kv th { width: 34%; text-align: left; font-weight: 500; color: #6b7280; padding: .4rem .5rem; border-bottom: 1px solid #f3f4f6; vertical-align: top; }
        .iso-report .iso-kv td { padding: .4rem .5rem; border-bottom: 1px solid #f3f4f6; color: #111827; }
        .iso-report .iso-data th { text-align: left; font-weight: 500; color: #6b7280; background: #f9fafb; padding: .45rem .5rem; border-bottom: 1px solid #e5e7eb; }
        .iso-report .iso-data td { padding: .45rem .5rem; border-bottom: 1px solid #f3f4f6; vertical-align: top; }
        .iso-report .num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
        .iso-report .iso-sub td { color: #6b7280; font-size: .8125rem; padding-left: 1.5rem; }
        .iso-report .iso-total td { font-weight: 600; background: #f9fafb; }
        .iso-report .iso-muted { color: #6b7280; font-size: .8125rem; }
    </style>
@endpush

@section('content')
<div class="w-full">
    @if(session('error'))
        <div class="bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-lg mb-6">{{ session('error') }}</div>
    @endif

    <div class="card mb-6">
        <div class="card-body flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <p class="text-sm text-gray-500">{{ $report['standard'] }} · organisation-level, all facilities</p>
                <h3 class="text-lg font-semibold text-gray-900">{{ $company->name }} — year {{ $fiscalYear }}</h3>
                <p class="text-xs text-gray-500 mt-1">
                    Same entries as the GHG Protocol inventory, grouped into ISO Categories 1–6.
                    Extra ISO disclosures are set in <a href="{{ route('settings.reporting', ['fiscal_year' => $fiscalYear]) }}" class="text-emerald-700 underline">Reporting settings</a>.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <form method="GET" action="{{ route('reports.iso14064') }}">
                    <select name="fiscal_year" onchange="this.form.submit()" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        @foreach($years->contains($fiscalYear) ? $years : $years->prepend($fiscalYear) as $year)
                            <option value="{{ $year }}" @selected((int) $year === $fiscalYear)>{{ $year }}</option>
                        @endforeach
                    </select>
                </form>
                @if($report['has_data'])
                    <a href="{{ route('reports.iso14064.pdf', ['fiscal_year' => $fiscalYear]) }}" class="btn btn-primary">Download PDF</a>
                @endif
            </div>
        </div>
    </div>

    @if($report['missing'] !== [])
        <div class="bg-amber-50 border border-amber-200 rounded-lg px-4 py-3 mb-6">
            <p class="text-sm font-medium text-amber-900">Disclosures not yet complete</p>
            <ul class="list-disc ml-5 mt-1 text-sm text-amber-800">
                @foreach($report['missing'] as $item)
                    <li>{{ $item }}</li>
                @endforeach
            </ul>
            <p class="text-xs text-amber-700 mt-2">The report can still be downloaded; these items are listed in it as missing.</p>
        </div>
    @endif

    @if($report['has_data'])
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
            @foreach([
                ['Total emissions', number_format($report['total_tonnes'], 2), 'tCO₂e'],
                ['Direct (Category 1)', number_format($report['direct_tonnes'], 2), 'tCO₂e'],
                ['Indirect (Categories 2–6)', number_format($report['indirect_tonnes'], 2), 'tCO₂e'],
                ['Uncertainty', '±' . $report['uncertainty']['total_percent'] . '%', 'overall'],
            ] as [$label, $value, $unit])
                <div class="card"><div class="card-body text-center">
                    <p class="text-xs uppercase tracking-wide text-gray-500">{{ $label }}</p>
                    <p class="text-xl font-semibold text-emerald-700 mt-1">{{ $value }}</p>
                    <p class="text-xs text-gray-400">{{ $unit }}</p>
                </div></div>
            @endforeach
        </div>

        <div class="card">
            <div class="card-body iso-report overflow-x-auto">
                @include('reports.partials.iso14064-body')
            </div>
        </div>
    @else
        <div class="card"><div class="card-body text-sm text-gray-600">
            No emissions recorded for {{ $fiscalYear }}. Enter data in Input Data, or pick another year.
        </div></div>
    @endif
</div>
@endsection
