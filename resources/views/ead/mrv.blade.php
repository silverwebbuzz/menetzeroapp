@extends('layouts.app')

@section('title', 'Full MRV — ' . ($facility->facility_name ?: $location->name))
@section('page-title', 'Abu Dhabi EAD Facility MRV')

@php
    use App\Support\Ead\EadReference;
    use App\Services\Ead\EadFullMrvService;

    $input = 'w-full border border-gray-300 rounded-lg px-3 py-2 text-sm disabled:bg-gray-50';
    $cell = 'w-full border border-gray-300 rounded px-2 py-1 text-xs disabled:bg-gray-50';
    $label = 'block text-xs font-medium text-gray-600 mb-1';
    $disabled = $canEdit ? '' : 'disabled';
    $saved = $mrv['saved'];
    $isSaved = $mrv['is_saved'];
    $suggest = $mrv['suggestions'];
    // Saved values once the page has been saved; until then, suggestions to check.
    $pick = fn (string $key) => old($key, $isSaved ? ($saved[$key] ?? null) : ($suggest[$key] ?? null));
    $streamOptions = collect($mrv['streams'])->mapWithKeys(fn ($s) => [$s['key'] => "{$s['id']} {$s['description']}"]);

    $instruments = old('instruments', $isSaved ? ($saved['instruments'] ?? []) : $suggest['instruments']);
    $gaps = old('data_gaps', $isSaved ? ($saved['data_gaps'] ?? []) : $suggest['data_gaps']);
    $roles = old('roles', $isSaved ? ($saved['roles'] ?? []) : $suggest['roles']);
    $measures = old('measures', $saved['measures'] ?? []);
    $methane = old('methane', $saved['methane'] ?? []);
    $rowsFor = fn (array $rows, int $max, int $spare = 2, int $min = 2) => min($max, max($min, count($rows) + $spare));
@endphp

@section('content')
<div class="max-w-7xl mx-auto">
    @foreach(['success' => 'bg-emerald-50 border-emerald-200 text-emerald-800', 'error' => 'bg-red-50 border-red-200 text-red-800'] as $key => $classes)
        @if(session($key))
            <div class="{{ $classes }} border rounded-lg px-4 py-3 mb-4 text-sm">{{ session($key) }}</div>
        @endif
    @endforeach
    @if(($errors ?? null)?->any())
        <div class="bg-red-50 border border-red-200 text-red-800 rounded-lg px-4 py-3 mb-4 text-sm">
            <ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="card mb-6">
        <div class="card-body flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <a href="{{ route('reports.ead.facility', ['location' => $location->id, 'year' => $year]) }}" class="text-xs text-emerald-700 underline">← Facility details</a>
                <h3 class="text-lg font-semibold text-gray-900 mt-1">Full MRV: {{ $facility->facility_name ?: $location->name }} — {{ $year }}</h3>
                <p class="text-xs text-gray-500">Sheets 3d1 to 4J of EAD's workbook: the monitoring plan for a facility at or above 25,000 tCO₂e.</p>
            </div>
            <form method="GET" action="{{ route('reports.ead.mrv', $location->id) }}">
                <label class="text-xs text-gray-500 block mb-1" for="mrv-year">Calendar year</label>
                <select id="mrv-year" name="year" onchange="this.form.submit()" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    @foreach($years as $option)
                        <option value="{{ $option }}" @selected((int) $option === $year)>{{ $option }}</option>
                    @endforeach
                </select>
            </form>
        </div>
    </div>

    @if($emissions['status'] !== 'above')
        <div class="bg-sky-50 border border-sky-200 text-sky-900 rounded-lg px-4 py-3 mb-6 text-sm">
            This site is below 25,000 tCO₂e for {{ $year }} ({{ number_format($emissions['total_tonnes'], 2) }} t), so EAD needs only the short declaration. You can still prepare the full monitoring plan; once saved, it is included in the workbook.
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
        <div class="card lg:col-span-2"><div class="card-body text-sm text-gray-700 space-y-2">
            <p><strong>What MENetZero fills for you:</strong> stream IDs, tonnes and the possible de-minimis / minor / major class; the calculation formula and factors (3d2); methane figures (3g); "not applicable" for measurement-based and fall-back approaches (3e, 3f).</p>
            <p><strong>What only you can state:</strong> tiers and uncertainty, measuring instruments, procedures, responsibilities, verification and mitigation. Suggestions are filled in below until you save; nothing reaches the workbook as yours until you click <em>Save full MRV</em>.</p>
            @unless($isSaved)
                <p class="text-amber-700">Not saved yet: the fields below show suggestions. Check and edit them, then save.</p>
            @endunless
        </div></div>
        <div class="card"><div class="card-body">
            <h4 class="font-semibold text-gray-900 mb-2">Full MRV checklist</h4>
            <ul class="space-y-1.5 text-sm">
                @foreach($checklist as [$text, $done, $required])
                    <li class="flex gap-2">
                        <span class="{{ $done ? 'text-emerald-600' : ($required ? 'text-amber-600' : 'text-gray-400') }}">{{ $done ? '✓' : '○' }}</span>
                        <span>{{ Str::after($text, 'Full MRV: ') }}@unless($required)<span class="text-gray-400"> (optional)</span>@endunless</span>
                    </li>
                @endforeach
            </ul>
        </div></div>
    </div>

    <form method="POST" action="{{ route('reports.ead.mrv.update', $location->id) }}">
        @csrf
        @method('PUT')
        <input type="hidden" name="year" value="{{ $year }}">

        {{-- 3d1 --}}
        <div class="card mb-6"><div class="card-body">
            <h4 class="font-semibold text-gray-900">Source streams: class, tier and uncertainty <span class="text-xs font-normal text-gray-500">· sheets 3d1 and 3d2 (b)</span></h4>
            <p class="text-xs text-gray-500 mt-1 mb-3">
                The possible class follows EAD's rule: the smallest streams that jointly stay under 1,000 t or 2 % of the total (up to 20,000 t) are de minimis; under 5,000 t or 10 % (up to 100,000 t), minor. De-minimis streams need no tier; minor ones may use tier 1. For a major stream, state the tier you meet and the uncertainty you achieve: for invoiced fuel, the supplier meter's maximum permissible error from its calibration certificate.
                Tier limits: 1 = ±7.5 %, 2 = ±5 %, 3 = ±2.5 %, 4 = ±1.5 %.
            </p>
            @if($mrv['streams'] === [])
                <p class="text-sm text-gray-500">No Scope 1 fuel entries recorded for {{ $year }} at this site.</p>
            @else
            <div class="overflow-x-auto">
                <table class="min-w-full text-xs">
                    <thead><tr class="text-left text-gray-500 border-b">
                        <th class="py-2 pr-2">Stream</th><th class="py-2 pr-2 text-right">t CO₂e</th><th class="py-2 pr-2">Possible</th>
                        <th class="py-2 pr-2">Selected class</th><th class="py-2 pr-2">Tier</th><th class="py-2 pr-2">Uncertainty ±%</th>
                        <th class="py-2 pr-2">Fuel stream type</th><th class="py-2 pr-2">Source of accuracy</th><th class="py-2 pr-2">Activity data from</th>
                    </tr></thead>
                    <tbody>
                    @foreach($mrv['streams'] as $i => $stream)
                        @php
                            $o = fn ($f) => old("streams.{$i}.{$f}", $stream['saved'] ? $stream[$f] : ($stream[$f] ?? $stream['suggested'][$f] ?? null));
                        @endphp
                        <tr class="border-b last:border-0 align-top">
                            <td class="py-2 pr-2 min-w-[12rem]">
                                <input type="hidden" name="streams[{{ $i }}][key]" value="{{ $stream['key'] }}">
                                <div class="font-medium text-gray-900">{{ $stream['id'] }} · {{ $stream['description'] }}</div>
                                <div class="text-gray-500">{{ $stream['quantity'] !== null ? number_format($stream['quantity'], 2) . ' ' . $stream['unit'] : 'no quantity' }} · {{ $stream['entries'] }} {{ Str::plural('entry', $stream['entries']) }}@if($stream['bill_entries']) ({{ $stream['bill_entries'] }} from invoices)@endif</div>
                            </td>
                            <td class="py-2 pr-2 text-right whitespace-nowrap">{{ number_format($stream['tonnes'], 2) }}</td>
                            <td class="py-2 pr-2 whitespace-nowrap">{{ $stream['possible_category'] }}</td>
                            <td class="py-2 pr-2"><select name="streams[{{ $i }}][category]" class="{{ $cell }}" {{ $disabled }}>
                                @foreach(EadReference::STREAM_CATEGORIES as $c)<option @selected($o('category') === $c)>{{ $c }}</option>@endforeach
                            </select></td>
                            <td class="py-2 pr-2"><select name="streams[{{ $i }}][tier]" class="{{ $cell }}" {{ $disabled }}>
                                <option value="">—</option>
                                @foreach(EadReference::TIER_UNCERTAINTY as $t => $u)<option value="{{ $t }}" @selected((string) $o('tier') === (string) $t)>Tier {{ $t }} (±{{ $u }}%)</option>@endforeach
                            </select></td>
                            <td class="py-2 pr-2 w-24"><input type="number" step="0.01" min="0" max="100" name="streams[{{ $i }}][uncertainty]" value="{{ $o('uncertainty') }}" class="{{ $cell }}" {{ $disabled }}></td>
                            @foreach(['stream_type' => EadReference::FUEL_STREAM_TYPES, 'accuracy_source' => EadReference::ACCURACY_SOURCES, 'data_source' => EadReference::ACCURACY_SOURCES] as $field => $options)
                                <td class="py-2 pr-2"><select name="streams[{{ $i }}][{{ $field }}]" class="{{ $cell }}" {{ $disabled }}>
                                    <option value="">—</option>
                                    @foreach($options as $option)<option @selected($o($field) === $option)>{{ $option }}</option>@endforeach
                                </select></td>
                            @endforeach
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @endif
        </div></div>

        {{-- 3d2 (a) --}}
        <div class="card mb-6"><div class="card-body">
            <h4 class="font-semibold text-gray-900">Calculation approach <span class="text-xs font-normal text-gray-500">· sheet 3d2 (a)</span></h4>
            <p class="text-xs text-gray-500 mt-1 mb-2">Written from your entries and kept up to date with them. Edit it only to add something; clearing it brings back the generated text.</p>
            <textarea name="calculation_description" rows="9" class="{{ $input }} font-mono text-xs" {{ $disabled }}>{{ old('calculation_description', $mrv['calculation_description']) }}</textarea>
        </div></div>

        {{-- 3d2 (c) --}}
        <div class="card mb-6"><div class="card-body">
            <h4 class="font-semibold text-gray-900">Measuring instruments <span class="text-xs font-normal text-gray-500">· sheet 3d2 (c), up to {{ EadReference::MAX_INSTRUMENTS }}</span></h4>
            <p class="text-xs text-gray-500 mt-1 mb-3">EAD accepts an invoice in place of a meter. For invoiced fuel, the supplier's meter is the instrument; enter its uncertainty from the supplier's calibration certificate if you have it. Add your own meters, weighbridges or tank gauges too.</p>
            <div class="overflow-x-auto">
                <table class="min-w-full text-xs">
                    <thead><tr class="text-left text-gray-500 border-b">
                        <th class="py-2 pr-2">Ref</th><th class="py-2 pr-2">Source stream</th><th class="py-2 pr-2">Type and description</th><th class="py-2 pr-2">Location</th>
                        <th class="py-2 pr-2">Unit</th><th class="py-2 pr-2">Range from</th><th class="py-2 pr-2">to</th><th class="py-2 pr-2">±%</th><th class="py-2 pr-2">Typical use from</th><th class="py-2 pr-2">to</th>
                    </tr></thead>
                    <tbody>
                    @for($i = 0; $i < $rowsFor($instruments, EadReference::MAX_INSTRUMENTS); $i++)
                        @php $row = $instruments[$i] ?? []; @endphp
                        <tr class="border-b last:border-0">
                            <td class="py-1 pr-2 text-gray-500">MI{{ sprintf('%02d', $i + 1) }}</td>
                            <td class="py-1 pr-2 min-w-[10rem]"><select name="instruments[{{ $i }}][stream_key]" class="{{ $cell }}" {{ $disabled }}>
                                <option value="">—</option>
                                @foreach($streamOptions as $key => $text)<option value="{{ $key }}" @selected(($row['stream_key'] ?? null) === $key)>{{ $text }}</option>@endforeach
                            </select></td>
                            <td class="py-1 pr-2 min-w-[14rem]"><input name="instruments[{{ $i }}][type]" value="{{ $row['type'] ?? '' }}" class="{{ $cell }}" {{ $disabled }}></td>
                            <td class="py-1 pr-2"><input name="instruments[{{ $i }}][location]" value="{{ $row['location'] ?? '' }}" class="{{ $cell }}" {{ $disabled }}></td>
                            <td class="py-1 pr-2 w-20"><input name="instruments[{{ $i }}][unit]" value="{{ $row['unit'] ?? '' }}" class="{{ $cell }}" {{ $disabled }}></td>
                            @foreach(['range_lower', 'range_upper', 'uncertainty', 'use_lower', 'use_upper'] as $f)
                                <td class="py-1 pr-2 w-20"><input type="number" step="any" min="0" name="instruments[{{ $i }}][{{ $f }}]" value="{{ $row[$f] ?? '' }}" class="{{ $cell }}" {{ $disabled }}></td>
                            @endforeach
                        </tr>
                    @endfor
                    </tbody>
                </table>
            </div>
        </div></div>

        {{-- 3f --}}
        <div class="card mb-6"><div class="card-body">
            <h4 class="font-semibold text-gray-900">Fall-back approach <span class="text-xs font-normal text-gray-500">· sheet 3f</span></h4>
            <p class="text-xs text-gray-500 mt-1 mb-3">Leave blank if every stream meets a tier: the workbook then says "Not applicable". A fall-back is allowed only if no tier is feasible and the whole facility stays within ±7.5 %. Measurement-based monitoring (CEMS, sheets 3e1 and 3e2) is not supported; those sheets state it is not used.</p>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div><label class="{{ $label }}">Description of the fall-back methodology</label><textarea name="fallback_description" rows="3" class="{{ $input }}" {{ $disabled }}>{{ old('fallback_description', $saved['fallback_description'] ?? '') }}</textarea></div>
                <div><label class="{{ $label }}">Justification</label><textarea name="fallback_justification" rows="3" class="{{ $input }}" {{ $disabled }}>{{ old('fallback_justification', $saved['fallback_justification'] ?? '') }}</textarea></div>
            </div>
        </div></div>

        {{-- 3g --}}
        <div class="card mb-6"><div class="card-body">
            <h4 class="font-semibold text-gray-900">Methane <span class="text-xs font-normal text-gray-500">· sheet 3g</span></h4>
            @if($facility->methane_occurs !== true)
                <p class="text-sm text-gray-600 mt-1">The facility details say methane does not occur here, so sheet 3g states N/A. Change that answer on the facility page if it does.</p>
            @else
                <dl class="grid grid-cols-1 md:grid-cols-3 gap-3 text-sm mt-2 mb-4">
                    <div><dt class="text-xs text-gray-500">Annual volume</dt><dd>{{ $mrv['methane']['volume'] }}</dd></div>
                    <div><dt class="text-xs text-gray-500">CO₂e</dt><dd>{{ $mrv['methane']['co2e'] }}</dd></div>
                    <div><dt class="text-xs text-gray-500">Estimated from</dt><dd class="text-xs">{{ $mrv['methane']['estimation_source'] ?? '—' }}</dd></div>
                </dl>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div><label class="{{ $label }}">Key methane sources (leave blank for the calculated sources)</label><textarea name="methane[key_sources]" rows="2" placeholder="{{ $mrv['methane']['key_sources'] }}" class="{{ $input }}" {{ $disabled }}>{{ $methane['key_sources'] ?? '' }}</textarea></div>
                    <div><label class="{{ $label }}">How methane is determined (leave blank for the calculated method)</label><textarea name="methane[procedures]" rows="2" placeholder="{{ $mrv['methane']['procedure'] }}" class="{{ $input }}" {{ $disabled }}>{{ $methane['procedures'] ?? '' }}</textarea></div>
                    <div><label class="{{ $label }}">Leak detection procedure: title</label><input name="methane[ldar_title]" value="{{ $methane['ldar_title'] ?? '' }}" class="{{ $input }}" {{ $disabled }}></div>
                    <div><label class="{{ $label }}">Person in charge and contact</label><input name="methane[ldar_responsible]" value="{{ $methane['ldar_responsible'] ?? '' }}" class="{{ $input }}" {{ $disabled }}></div>
                    <div class="md:col-span-2"><label class="{{ $label }}">Leak detection procedure: description and frequency</label><textarea name="methane[ldar_description]" rows="2" class="{{ $input }}" {{ $disabled }}>{{ $methane['ldar_description'] ?? '' }}</textarea></div>
                </div>
            @endif
        </div></div>

        {{-- 4h --}}
        <div class="card mb-6"><div class="card-body">
            <h4 class="font-semibold text-gray-900">Verification and data gaps <span class="text-xs font-normal text-gray-500">· sheet 4h</span></h4>
            <label class="{{ $label }} mt-3">How the reported data are verified</label>
            <textarea name="verification" rows="4" class="{{ $input }}" {{ $disabled }}>{{ $pick('verification') }}</textarea>

            <p class="text-xs text-gray-500 mt-4 mb-2">Data gaps: periods with no record for a stream, why, and how the missing amount was estimated. @unless($isSaved) Rows below were found from invoice periods; check them before saving. @endunless</p>
            <div class="overflow-x-auto">
                <table class="min-w-full text-xs">
                    <thead><tr class="text-left text-gray-500 border-b">
                        <th class="py-2 pr-2">Source stream</th><th class="py-2 pr-2">From</th><th class="py-2 pr-2">Until</th><th class="py-2 pr-2">Description, reason and method</th><th class="py-2 pr-2">Estimated t CO₂e</th><th class="py-2 pr-2">Source of estimate</th>
                    </tr></thead>
                    <tbody>
                    @for($i = 0; $i < $rowsFor($gaps, EadReference::MAX_DATA_GAPS, 1, 1); $i++)
                        @php $row = $gaps[$i] ?? []; @endphp
                        <tr class="border-b last:border-0">
                            <td class="py-1 pr-2 min-w-[10rem]"><select name="data_gaps[{{ $i }}][stream_key]" class="{{ $cell }}" {{ $disabled }}>
                                <option value="">—</option>
                                @foreach($streamOptions as $key => $text)<option value="{{ $key }}" @selected(($row['stream_key'] ?? null) === $key)>{{ $text }}</option>@endforeach
                            </select></td>
                            <td class="py-1 pr-2"><input type="date" name="data_gaps[{{ $i }}][from]" value="{{ $row['from'] ?? '' }}" class="{{ $cell }}" {{ $disabled }}></td>
                            <td class="py-1 pr-2"><input type="date" name="data_gaps[{{ $i }}][until]" value="{{ $row['until'] ?? '' }}" class="{{ $cell }}" {{ $disabled }}></td>
                            <td class="py-1 pr-2 min-w-[16rem]"><input name="data_gaps[{{ $i }}][description]" value="{{ $row['description'] ?? '' }}" class="{{ $cell }}" {{ $disabled }}></td>
                            <td class="py-1 pr-2 w-24"><input type="number" step="any" min="0" name="data_gaps[{{ $i }}][tonnes]" value="{{ $row['tonnes'] ?? '' }}" class="{{ $cell }}" {{ $disabled }}></td>
                            <td class="py-1 pr-2"><input name="data_gaps[{{ $i }}][source]" value="{{ $row['source'] ?? '' }}" class="{{ $cell }}" {{ $disabled }}></td>
                        </tr>
                    @endfor
                    </tbody>
                </table>
            </div>
        </div></div>

        {{-- 4I --}}
        <div class="card mb-6"><div class="card-body">
            <h4 class="font-semibold text-gray-900">Management and QA <span class="text-xs font-normal text-gray-500">· sheet 4I</span></h4>
            <p class="text-xs text-gray-500 mt-1 mb-2">(a) Who is responsible for monitoring and reporting, up to {{ EadReference::MAX_ROLES }} posts.</p>
            @for($i = 0; $i < $rowsFor($roles, EadReference::MAX_ROLES, 1, 2); $i++)
                <div class="grid grid-cols-1 md:grid-cols-3 gap-2 mb-2">
                    <input name="roles[{{ $i }}][title]" value="{{ $roles[$i]['title'] ?? '' }}" placeholder="Job title / post" class="{{ $input }}" {{ $disabled }}>
                    <input name="roles[{{ $i }}][responsibilities]" value="{{ $roles[$i]['responsibilities'] ?? '' }}" placeholder="Responsibilities" class="{{ $input }} md:col-span-2" {{ $disabled }}>
                </div>
            @endfor

            @foreach(['qa_equipment' => '(b) Quality assurance of measuring equipment', 'qa_validation' => '(c) Internal review and validation of data'] as $group => $heading)
                @php $values = old($group, $isSaved ? ($saved[$group] ?? []) : $suggest[$group]); @endphp
                <p class="text-xs text-gray-500 mt-4 mb-2">{{ $heading }}</p>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    @foreach(EadReference::PROCEDURE_FIELDS as $field => $fieldLabel)
                        <div class="{{ $field === 'description' ? 'md:col-span-3' : '' }}">
                            <label class="{{ $label }}">{{ $fieldLabel }}</label>
                            @if($field === 'description')
                                <textarea name="{{ $group }}[{{ $field }}]" rows="3" class="{{ $input }}" {{ $disabled }}>{{ $values[$field] ?? '' }}</textarea>
                            @else
                                <input name="{{ $group }}[{{ $field }}]" value="{{ $values[$field] ?? '' }}" class="{{ $input }}" {{ $disabled }}>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endforeach

            <label class="{{ $label }} mt-4">(d) Further QA/QC details</label>
            <textarea name="qa_other" rows="2" class="{{ $input }}" {{ $disabled }}>{{ old('qa_other', $saved['qa_other'] ?? '') }}</textarea>
        </div></div>

        {{-- 4J --}}
        <div class="card mb-6"><div class="card-body">
            <h4 class="font-semibold text-gray-900">Mitigation measures <span class="text-xs font-normal text-gray-500">· sheet 4J, up to {{ EadReference::MAX_MEASURES }}</span></h4>
            <p class="text-xs text-gray-500 mt-1 mb-3">One row per measure, taken, planned or under study. Leave unknown figures blank, and say in Methodology how any reduction was worked out.</p>
            <div class="overflow-x-auto">
                <table class="min-w-full text-xs">
                    <thead><tr class="text-left text-gray-500 border-b">
                        <th class="py-2 pr-2">Description</th><th class="py-2 pr-2">Category</th><th class="py-2 pr-2">Scope</th><th class="py-2 pr-2">GHG</th><th class="py-2 pr-2">Start</th><th class="py-2 pr-2">Status</th>
                        <th class="py-2 pr-2">Pre-measure reference</th><th class="py-2 pr-2">Reduction this year (t)</th><th class="py-2 pr-2">Expected per year (t)</th><th class="py-2 pr-2">Methodology</th><th class="py-2 pr-2">Verification</th>
                    </tr></thead>
                    <tbody>
                    @for($i = 0; $i < $rowsFor($measures, EadReference::MAX_MEASURES); $i++)
                        @php $row = $measures[$i] ?? []; @endphp
                        <tr class="border-b last:border-0 align-top">
                            <td class="py-1 pr-2 min-w-[14rem]"><input name="measures[{{ $i }}][description]" value="{{ $row['description'] ?? '' }}" class="{{ $cell }}" {{ $disabled }}></td>
                            @foreach(['category' => EadReference::MEASURE_CATEGORIES, 'scope' => [1, 2, 3], 'gas' => EadReference::MEASURE_GASES] as $field => $options)
                                <td class="py-1 pr-2"><select name="measures[{{ $i }}][{{ $field }}]" class="{{ $cell }}" {{ $disabled }}>
                                    <option value="">—</option>
                                    @foreach($options as $option)<option @selected((string) ($row[$field] ?? '') === (string) $option)>{{ $option }}</option>@endforeach
                                </select></td>
                            @endforeach
                            <td class="py-1 pr-2 w-20"><input type="number" min="1990" max="2100" name="measures[{{ $i }}][start_year]" value="{{ $row['start_year'] ?? '' }}" class="{{ $cell }}" {{ $disabled }}></td>
                            <td class="py-1 pr-2"><select name="measures[{{ $i }}][status]" class="{{ $cell }}" {{ $disabled }}>
                                <option value="">—</option>
                                @foreach(EadReference::MEASURE_STATUSES as $option)<option @selected(($row['status'] ?? '') === $option)>{{ $option }}</option>@endforeach
                            </select></td>
                            <td class="py-1 pr-2"><input name="measures[{{ $i }}][reference]" value="{{ $row['reference'] ?? '' }}" class="{{ $cell }}" {{ $disabled }}></td>
                            <td class="py-1 pr-2 w-24"><input type="number" step="any" min="0" name="measures[{{ $i }}][reporting_reduction]" value="{{ $row['reporting_reduction'] ?? '' }}" class="{{ $cell }}" {{ $disabled }}></td>
                            <td class="py-1 pr-2 w-24"><input type="number" step="any" min="0" name="measures[{{ $i }}][expected_reduction]" value="{{ $row['expected_reduction'] ?? '' }}" class="{{ $cell }}" {{ $disabled }}></td>
                            <td class="py-1 pr-2 min-w-[10rem]"><input name="measures[{{ $i }}][methodology]" value="{{ $row['methodology'] ?? '' }}" class="{{ $cell }}" {{ $disabled }}></td>
                            <td class="py-1 pr-2"><select name="measures[{{ $i }}][verification]" class="{{ $cell }}" {{ $disabled }}>
                                <option value="">—</option>
                                @foreach(EadReference::MEASURE_VERIFICATION as $option)<option @selected(($row['verification'] ?? '') === $option)>{{ $option }}</option>@endforeach
                            </select></td>
                        </tr>
                    @endfor
                    </tbody>
                </table>
            </div>
            <label class="{{ $label }} mt-4">Other relevant information (N/A if none)</label>
            <textarea name="mitigation_other" rows="2" class="{{ $input }}" {{ $disabled }}>{{ $pick('mitigation_other') }}</textarea>
        </div></div>

        @if($canEdit)
            <div class="flex justify-end gap-2 mb-10">
                <a href="{{ route('reports.ead.facility', ['location' => $location->id, 'year' => $year]) }}" class="btn btn-secondary">Back</a>
                <button type="submit" class="btn btn-primary">Save full MRV</button>
            </div>
        @else
            <p class="text-sm text-gray-500 mb-10">You can view this page; editing needs permission to edit locations.</p>
        @endif
    </form>
</div>
@endsection
