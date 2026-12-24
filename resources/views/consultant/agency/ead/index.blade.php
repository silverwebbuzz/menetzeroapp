@extends('consultant.layouts.app')

@section('title', 'Abu Dhabi EAD MRV')

@php
    $thresholdBadges = [
        'above' => ['≥ 25,000 t · full MRV', 'bg-red-50 text-red-800 border-red-200'],
        'near' => ['Close to threshold', 'bg-amber-50 text-amber-800 border-amber-200'],
        'below' => ['Below threshold', 'bg-emerald-50 text-emerald-800 border-emerald-200'],
        'no_data' => ['No Scope 1 data', 'bg-gray-50 text-gray-700 border-gray-200'],
        'electric' => ['Fully electric', 'bg-emerald-50 text-emerald-800 border-emerald-200'],
    ];
    $daysLeft = $board['days_left'];
@endphp

@section('content')
<div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4 mb-6">
    <div>
        <h1 class="text-2xl font-bold text-gray-900">Abu Dhabi EAD MRV</h1>
        <p class="text-sm text-gray-600 mt-1 max-w-3xl">
            Every Abu Dhabi site of your active clients for calendar year {{ $board['year'] }}.
            Open a site to complete it in that client's workspace, then send the workbook to the client for approval:
            EAD holds the operator responsible for what is submitted.
        </p>
    </div>
    <form method="GET" action="{{ route('consultant.ead.index') }}">
        <label class="text-xs text-gray-500 block mb-1" for="ead-year">Calendar year</label>
        <select id="ead-year" name="year" onchange="this.form.submit()" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
            @foreach($years as $option)
                <option value="{{ $option }}" @selected((int) $option === $board['year'])>{{ $option }}</option>
            @endforeach
        </select>
    </form>
</div>

@if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-lg mb-6">{{ session('error') }}</div>
@endif
@if(session('success'))
    <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-lg mb-6">{{ session('success') }}</div>
@endif

<div class="grid grid-cols-2 lg:grid-cols-5 gap-3 mb-6">
    @foreach([
        ['Due to EAD', $board['deadline']->format('d M Y'), $daysLeft >= 0 ? "{$daysLeft} days left" : abs($daysLeft) . ' days ago'],
        ['Abu Dhabi sites', $board['counts']['sites'], 'across active clients'],
        ['Need full MRV', $board['counts']['above'], 'at or above 25,000 t'],
        ['Details missing', $board['counts']['incomplete'], 'sites with required gaps'],
        ['Approved by client', $board['counts']['approved'] . ' / ' . $board['counts']['sites'], 'ready to submit'],
    ] as [$label, $value, $hint])
        <div class="rounded-xl border border-gray-200 bg-white px-4 py-3">
            <div class="text-xs text-gray-500">{{ $label }}</div>
            <div class="text-lg font-semibold text-gray-900 tabular-nums">{{ $value }}</div>
            <div class="text-xs {{ $label === 'Due to EAD' && $daysLeft < 30 ? 'text-red-700 font-medium' : 'text-gray-400' }}">{{ $hint }}</div>
        </div>
    @endforeach
</div>

<div class="bg-white border border-gray-200 rounded-xl overflow-x-auto">
    <table class="min-w-full text-sm">
        <thead class="bg-gray-50 text-left text-gray-500">
            <tr>
                <th class="px-4 py-3 font-medium">Client · site</th>
                <th class="px-4 py-3 font-medium text-right">Scope 1 CO₂ + CH₄</th>
                <th class="px-4 py-3 font-medium">Threshold</th>
                <th class="px-4 py-3 font-medium">Details</th>
                <th class="px-4 py-3 font-medium">Evidence</th>
                <th class="px-4 py-3 font-medium">Client approval</th>
                <th class="px-4 py-3 font-medium"></th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            @forelse($board['rows'] as $row)
                @php
                    [$tLabel, $tClasses] = $thresholdBadges[$row['emissions']['status'] === 'no_data' && $row['fully_electric'] ? 'electric' : $row['emissions']['status']];
                    [$aLabel, $aClasses] = $states[$row['approval_state']];
                @endphp
                <tr class="align-top">
                    <td class="px-4 py-3">
                        <div class="font-medium text-gray-900">{{ $row['client'] }}</div>
                        <div class="text-xs text-gray-500">{{ $row['facility_name'] }}{{ $row['location']->city ? ' · ' . $row['location']->city : '' }}</div>
                    </td>
                    <td class="px-4 py-3 text-right tabular-nums whitespace-nowrap">
                        {{ number_format($row['emissions']['total_tonnes'], 2) }} t
                        <div class="text-xs text-gray-400">{{ $row['emissions']['threshold_percent'] }}% of 25,000</div>
                    </td>
                    <td class="px-4 py-3">
                        <span class="inline-block border rounded-full px-2 py-0.5 text-xs whitespace-nowrap {{ $tClasses }}">{{ $tLabel }}</span>
                        {{-- At or above the threshold the workbook cannot be downloaded or sent without Full MRV; the agency buys it at the partner price. --}}
                        @if($row['full_mrv']['state'] === 'required')
                            <form method="POST" action="{{ route('consultant.ead.full-mrv.buy', [$row['engagement'], $row['location']]) }}" class="mt-2">
                                @csrf
                                <input type="hidden" name="year" value="{{ $board['year'] }}">
                                <button type="submit" class="text-xs text-emerald-700 underline whitespace-nowrap">Add Full MRV · AED {{ number_format($partnerPrice) }}</button>
                            </form>
                        @elseif($row['full_mrv']['state'] === 'held')
                            <div class="text-xs text-emerald-700 mt-1 whitespace-nowrap">Full MRV added</div>
                        @elseif($row['full_mrv']['state'] === 'included' && $row['full_mrv']['required'])
                            <div class="text-xs text-emerald-700 mt-1 whitespace-nowrap">Full MRV included</div>
                        @endif
                    </td>
                    <td class="px-4 py-3">
                        @if($row['missing'] === 0)
                            <span class="text-emerald-700 text-xs">Complete</span>
                        @else
                            <span class="text-amber-700 text-xs" title="{{ implode("\n", $row['missing_labels']) }}">{{ $row['missing'] }} required {{ Str::plural('item', $row['missing']) }} missing</span>
                            <div class="text-xs text-gray-400 max-w-xs truncate">{{ $row['missing_labels'][0] }}@if($row['missing'] > 1) …@endif</div>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-xs whitespace-nowrap">
                        @if($row['evidence_percent'] === null)
                            <span class="text-gray-400">—</span>
                        @elseif($row['evidence_missing'] === 0)
                            <span class="text-emerald-700">All documented</span>
                        @else
                            <span class="{{ $row['evidence_percent'] >= 80 ? 'text-amber-700' : 'text-red-700' }}">{{ rtrim(rtrim(number_format($row['evidence_percent'], 1), '0'), '.') }}% documented</span>
                            <div class="text-gray-400">{{ $row['evidence_missing'] }} {{ Str::plural('entry', $row['evidence_missing']) }} without</div>
                        @endif
                    </td>
                    <td class="px-4 py-3">
                        <span class="inline-block border rounded-full px-2 py-0.5 text-xs whitespace-nowrap {{ $aClasses }}">{{ $aLabel }}</span>
                        @if($row['approval'])
                            <div class="text-xs text-gray-400 mt-1">
                                @if($row['approval']->decided_at)
                                    {{ $row['approval']->decided_name }}, {{ $row['approval']->decided_at->format('d M Y') }}
                                @else
                                    Sent to {{ $row['approval']->approver_name }}, {{ $row['approval']->created_at->format('d M Y') }}
                                @endif
                            </div>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-right">
                        <form action="{{ route('consultant.workspace.enter', $row['engagement']) }}" method="POST">
                            @csrf
                            <input type="hidden" name="ead_location" value="{{ $row['location']->id }}">
                            <input type="hidden" name="year" value="{{ $board['year'] }}">
                            <button type="submit" class="btn btn-primary text-xs py-2">Open</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="px-4 py-8 text-center text-gray-500">
                        None of your active clients has a site in Abu Dhabi emirate. A location counts when its city is in the
                        emirate (Abu Dhabi, Al Ain, Mussafah, Ruwais …) or, with no city, when the client's emirate is Abu Dhabi.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

@if($board['clients_without_sites'] !== [] && $board['rows']->isNotEmpty())
    <p class="text-xs text-gray-500 mt-3">
        No Abu Dhabi sites: {{ implode(', ', array_slice($board['clients_without_sites'], 0, 12)) }}@if(count($board['clients_without_sites']) > 12) and {{ count($board['clients_without_sites']) - 12 }} more @endif.
    </p>
@endif
@endsection
