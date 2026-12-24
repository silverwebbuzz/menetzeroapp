@extends('layouts.app')

@section('title', 'EAD MRV — ' . ($facility->facility_name ?: $location->name))
@section('page-title', 'Abu Dhabi EAD Facility MRV')

@php
    use App\Support\Ead\EadReference;

    $input = 'w-full border border-gray-300 rounded-lg px-3 py-2 text-sm disabled:bg-gray-50';
    $label = 'block text-xs font-medium text-gray-600 mb-1';
    $disabled = $canEdit ? '' : 'disabled';
    $statusText = [
        'above' => ['At or above the 25,000 tCO₂e threshold. The full workbook applies: complete this page, then the Full MRV page for sheets 3d1 to 4J (tiers, measuring instruments, data gaps, QA, mitigation).', 'bg-red-50 border-red-200 text-red-900'],
        'near' => ['Below the threshold, but within 20% of it. You only need the short declaration, but a busier year could cross 25,000 t.', 'bg-amber-50 border-amber-200 text-amber-900'],
        'below' => ['Below the 25,000 tCO₂e threshold: EAD only needs the guidance-tab explanation plus sheets 2c1 and 2c2 (Technical Guidance FAQ Q8). The workbook below covers all of it.', 'bg-emerald-50 border-emerald-200 text-emerald-900'],
        'no_data' => ["No Scope 1 entries recorded for {$year} at this site. If the site burns fuel (generators, boilers, vehicles, forklifts), record it first; a fully electric site can still file the short declaration.", 'bg-gray-50 border-gray-200 text-gray-800'],
    ][$emissions['status']];
    $products = old('products', $facility->productRows());
    $productRows = min(EadReference::MAX_PRODUCTS, max(3, count($products) + 2));
    $contacts = ['primary_contact' => 'Primary contact (required)', 'alternative_contact' => 'Alternative contact'];
    $requiredMissing = collect($checklist)->where('required', true)->where('done', false)->count();
    // At or above the threshold without Full MRV nothing can leave the platform.
    $outputsBlocked = $fullMrvAccess['state'] === 'required';
@endphp

@section('content')
<div class="w-full">
    @if(($errors ?? null)?->any())
        <div class="bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-lg mb-6">
            @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif

    <div class="card mb-6">
        <div class="card-body flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <a href="{{ route('reports.ead', ['year' => $year]) }}" class="text-xs text-emerald-700 underline">← All Abu Dhabi sites</a>
                <h3 class="text-lg font-semibold text-gray-900 mt-1">{{ $facility->facility_name ?: $location->name }} — {{ $year }}</h3>
                <p class="text-xs text-gray-500">Location: {{ $location->name }}{{ $location->city ? ' · ' . $location->city : '' }}</p>
            </div>
            <div class="flex flex-wrap items-end gap-2">
                <form method="GET" action="{{ route('reports.ead.facility', $location->id) }}">
                    <label class="text-xs text-gray-500 block mb-1" for="ead-year">Calendar year</label>
                    <select id="ead-year" name="year" onchange="this.form.submit()" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        @foreach($years as $option)
                            <option value="{{ $option }}" @selected((int) $option === $year)>{{ $option }}</option>
                        @endforeach
                    </select>
                </form>
                @if($template && !$outputsBlocked)
                    <a href="{{ route('reports.ead.download', ['location' => $location->id, 'year' => $year]) }}" class="btn btn-primary">Download EAD workbook</a>
                @endif
                @if($facility->exists && ($emissions['status'] === 'above' || !empty($facility->mrv)))
                    <a href="{{ route('reports.ead.mrv', ['location' => $location->id, 'year' => $year]) }}" class="btn {{ $emissions['status'] === 'above' ? 'btn-primary' : 'btn-secondary' }}">Full MRV (3d1–4J)</a>
                @endif
                @if($evidence['counts']['entries'] > 0 && !$outputsBlocked)
                    <a href="{{ route('reports.ead.evidence', ['location' => $location->id, 'year' => $year]) }}" class="btn btn-secondary">Download evidence pack (.zip)</a>
                @endif
                @if(!$template)
                    <a href="{{ route('reports.ead', ['year' => $year]) }}" class="btn btn-secondary">Upload EAD template first</a>
                @endif
            </div>
        </div>
    </div>

    <div class="{{ $statusText[1] }} border rounded-lg px-4 py-3 mb-6 text-sm">
        {{ $statusText[0] }}
        @if($facility->exists && $emissions['status'] !== 'above' && empty($facility->mrv))
            <a href="{{ route('reports.ead.mrv', ['location' => $location->id, 'year' => $year]) }}" class="underline ml-1">Prepare the full monitoring plan anyway</a>
        @endif
    </div>

    @include('ead.partials.full-mrv-notice')

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
        <div class="card lg:col-span-2">
            <div class="card-body">
                <h4 class="font-semibold text-gray-900 mb-3">Emissions EAD counts for {{ $year }}</h4>
                <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-4">
                    @foreach([
                        ['Total (CO₂ + CH₄)', number_format($emissions['total_tonnes'], 2) . ' t'],
                        ['CO₂', number_format($emissions['co2_tonnes'], 2) . ' t'],
                        ['CH₄ (AR5, as CO₂e)', number_format($emissions['ch4_tonnes'], 3) . ' t'],
                        ['Of the 25,000 t threshold', $emissions['threshold_percent'] . '%'],
                    ] as [$name, $value])
                        <div class="bg-gray-50 rounded-lg px-3 py-2">
                            <p class="text-xs text-gray-500">{{ $name }}</p>
                            <p class="text-base font-semibold text-gray-900 tabular-nums">{{ $value }}</p>
                        </div>
                    @endforeach
                </div>

                @if($emissions['sources'] !== [])
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-gray-500 border-b border-gray-200">
                                <th class="py-2 pr-3 font-medium">Emission source → source stream</th>
                                <th class="py-2 pr-3 font-medium text-right">Activity</th>
                                <th class="py-2 font-medium text-right">tCO₂e</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($emissions['sources'] as $i => $source)
                                <tr class="border-b border-gray-100 font-medium">
                                    <td class="py-2 pr-3">S{{ sprintf('%02d', $i + 1) }} · {{ $source['name'] }}</td>
                                    <td></td>
                                    <td class="py-2 text-right tabular-nums">{{ number_format($source['total_tonnes'], 2) }}</td>
                                </tr>
                                @foreach($source['streams'] as $stream)
                                    <tr class="border-b border-gray-50 text-gray-600">
                                        <td class="py-1.5 pr-3 pl-5">{{ $stream['fuel'] }}</td>
                                        <td class="py-1.5 pr-3 text-right tabular-nums">{{ $stream['quantity'] !== null ? number_format($stream['quantity'], 2) . ' ' . $stream['unit'] : '—' }}</td>
                                        <td class="py-1.5 text-right tabular-nums">{{ number_format($stream['tonnes'], 2) }}</td>
                                    </tr>
                                @endforeach
                            @endforeach
                        </tbody>
                    </table>
                @endif

                <p class="text-xs text-gray-500 mt-3">
                    Not counted (outside EAD's MRV): electricity and Scope 3
                    @if($emissions['excluded']['refrigerant_tonnes'] > 0), refrigerant leakage {{ number_format($emissions['excluded']['refrigerant_tonnes'], 2) }} t @endif
                    @if($emissions['excluded']['n2o_tonnes'] > 0), N₂O {{ number_format($emissions['excluded']['n2o_tonnes'], 3) }} t @endif.
                    @if($emissions['prorated']) Measurement periods that cross 1 January are split between years by days. @endif
                    @if($emissions['unsplit_tonnes'] > 0) {{ number_format($emissions['unsplit_tonnes'], 2) }} t comes from factors with no per-gas split and is counted as CO₂. @endif
                </p>
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                <h4 class="font-semibold text-gray-900 mb-1">Ready to submit?</h4>
                <p class="text-xs text-gray-500 mb-3">
                    @if($requiredMissing === 0) Everything EAD marks as required is filled in. @else {{ $requiredMissing }} required {{ Str::plural('item', $requiredMissing) }} still missing; the workbook can be downloaded anyway and those cells stay blank. @endif
                </p>
                <ul class="space-y-1.5 text-sm">
                    @foreach($checklist as $item)
                        <li class="flex gap-2">
                            <span class="{{ $item['done'] ? 'text-emerald-600' : ($item['required'] ? 'text-amber-600' : 'text-gray-400') }}">{{ $item['done'] ? '✓' : '○' }}</span>
                            <span class="{{ $item['done'] ? 'text-gray-700' : 'text-gray-900' }}">{{ $item['label'] }}@unless($item['required'])<span class="text-gray-400"> (optional)</span>@endunless</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>

    @php
        $evCounts = $evidence['counts'];
        $evCoverage = $evidence['coverage_percent'];
        $evClasses = $evCoverage === null ? 'bg-gray-50 text-gray-700 border-gray-200'
            : ($evCoverage >= 100 ? 'bg-emerald-50 text-emerald-800 border-emerald-200'
            : ($evCoverage >= 80 ? 'bg-amber-50 text-amber-800 border-amber-200' : 'bg-red-50 text-red-800 border-red-200'));
    @endphp
    <div class="card mb-6"><div class="card-body">
        <div class="flex flex-col md:flex-row md:items-start md:justify-between gap-4">
            <div>
                <div class="flex items-center gap-2">
                    <h4 class="font-semibold text-gray-900">Evidence</h4>
                    <span class="text-xs border rounded-full px-2 py-0.5 {{ $evClasses }}">
                        @if($evCoverage === null) No entries @else {{ rtrim(rtrim(number_format($evCoverage, 1), '0'), '.') }}% of tonnes backed by a document @endif
                    </span>
                </div>
                <p class="text-xs text-gray-500 mt-1 max-w-3xl">EAD accepts fuel invoices as the record of how much was burned. Keep them for five years: EAD or a verifier can ask for them. A fuel invoice read with Upload bill is attached to its entry automatically, and its own billing period decides which year it counts in.</p>
            </div>
            @if($billsEnabled && $canEdit)
                <a href="{{ route('bills.index') }}" class="btn btn-secondary shrink-0">Upload a fuel invoice</a>
            @endif
        </div>

        @if($evCounts['entries'] > 0)
            <p class="text-sm text-gray-700 mt-3">
                {{ $evCounts['entries'] }} {{ Str::plural('entry', $evCounts['entries']) }} counted ·
                {{ $evCounts['with_document'] }} with a document
                @if($evCounts['from_bill'] > 0) ({{ $evCounts['from_bill'] }} from Upload bill) @endif
                @if($evCounts['missing'] > 0) · <span class="text-red-700 font-medium">{{ $evCounts['missing'] }} without</span> @endif
                @if($evCounts['warnings'] > 0) · <span class="text-amber-700">{{ $evCounts['warnings'] }} to check</span> @endif
            </p>
            <div class="overflow-x-auto mt-3">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="text-left text-xs text-gray-500 border-b">
                            <th class="py-2 pr-3">Date / period</th>
                            <th class="py-2 pr-3">Source</th>
                            <th class="py-2 pr-3 text-right">Quantity</th>
                            <th class="py-2 pr-3 text-right">t CO₂e</th>
                            <th class="py-2 pr-3">Evidence</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($evidence['entries'] as $entry)
                            <tr class="border-b last:border-0 align-top">
                                <td class="py-2 pr-3 text-gray-700 whitespace-nowrap">
                                    {{ $entry['date'] ?? '—' }}
                                    @if($entry['period'])<div class="text-xs text-gray-400">{{ $entry['period'] }}</div>@endif
                                </td>
                                <td class="py-2 pr-3">
                                    <div class="text-gray-900">{{ $entry['fuel'] }}</div>
                                    <div class="text-xs text-gray-500">{{ $entry['source'] }}@if($entry['supplier']) · {{ $entry['supplier'] }}@endif @if($entry['invoice_number']) · Inv. {{ $entry['invoice_number'] }}@endif</div>
                                </td>
                                <td class="py-2 pr-3 text-right whitespace-nowrap">{{ $entry['quantity'] !== null ? number_format($entry['quantity'], 2) . ' ' . $entry['unit'] : '—' }}</td>
                                <td class="py-2 pr-3 text-right whitespace-nowrap">{{ number_format($entry['tonnes'], 2) }}</td>
                                <td class="py-2 pr-3">
                                    @forelse($entry['documents'] as $doc)
                                        <a href="{{ route('quick-input.documents.download', ['id' => $entry['id'], 'index' => $doc['index']]) }}" class="block text-emerald-700 underline text-xs">{{ $doc['filename'] }}</a>
                                    @empty
                                        <span class="text-xs text-red-700">No document</span>
                                        @if($canEdit)
                                            <a href="{{ route('quick-input.edit', $entry['id']) }}" class="text-xs text-emerald-700 underline ml-1">Attach</a>
                                        @endif
                                    @endforelse
                                    @foreach($entry['warnings'] as $warning)
                                        <div class="text-xs text-amber-700 mt-1">{{ $warning }}</div>
                                    @endforeach
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div></div>

    @php
        [$approvalLabel, $approvalClasses] = $approvalStates[$approvalState];
        $contact = $facility->primary_contact ?? [];
    @endphp
    <div class="card mb-6"><div class="card-body">
        <div class="flex flex-col md:flex-row md:items-start md:justify-between gap-4">
            <div>
                <h4 class="font-semibold text-gray-900">Client approval</h4>
                <p class="text-xs text-gray-500 mt-1 max-w-2xl">EAD holds the facility operator responsible for the report. Send the workbook to the person who signs off for the operator; they review the exact file and approve it by typing their name. No MENetZero login is needed.</p>
                <p class="mt-2"><span class="inline-block border rounded-full px-2 py-0.5 text-xs {{ $approvalClasses }}">{{ $approvalLabel }}</span></p>
                @if($approval)
                    <p class="text-sm text-gray-700 mt-2">
                        Sent to {{ $approval->approver_name }} ({{ $approval->approver_email }}) on {{ $approval->created_at->format('d M Y') }}
                        @if($approval->requester) by {{ $approval->requester->name }}@endif.
                        @if($approval->decided_at)
                            {{ $approval->status === 'approved' ? 'Approved' : 'Changes requested' }} by {{ $approval->decided_name }} on {{ $approval->decided_at->format('d M Y, H:i') }}.
                        @elseif($approvalState === 'pending')
                            Link valid until {{ $approval->expires_at->format('d M Y') }}.
                        @endif
                    </p>
                    @if($approval->decision_note)
                        <p class="text-sm text-gray-700 mt-1 whitespace-pre-line">“{{ $approval->decision_note }}”</p>
                    @endif
                    @if($approvalState === 'outdated')
                        <p class="text-sm text-amber-800 mt-1">The facility details or emissions have changed since this was sent, so the {{ $approval->status === 'approved' ? 'approval' : 'request' }} no longer matches what would be submitted. Send it again.</p>
                    @endif
                @endif
            </div>
            @if($approval)
                <div class="flex flex-wrap gap-2 shrink-0">
                    <a href="{{ route('reports.ead.approval.workbook', [$location->id, $approval->id]) }}" class="btn btn-secondary">{{ $approvalState === 'approved' ? 'Download approved workbook' : 'Download sent workbook' }}</a>
                    @if($canEdit && $approval->status === 'pending')
                        <form method="POST" action="{{ route('reports.ead.approval.cancel', [$location->id, $approval->id]) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-secondary">Cancel request</button>
                        </form>
                    @endif
                </div>
            @endif
        </div>

        @if(session('ead_approval_url'))
            <div class="mt-4 rounded-lg border border-sky-200 bg-sky-50 px-4 py-3">
                <label class="block text-xs font-medium text-sky-900 mb-1" for="ead-approval-url">Approval link, shown only now. You can also send it by WhatsApp; anyone with it can approve, so send it only to the approver.</label>
                <input id="ead-approval-url" readonly value="{{ session('ead_approval_url') }}" onclick="this.select()" class="w-full border border-sky-200 bg-white rounded-lg px-3 py-2 text-sm font-mono">
            </div>
        @endif

        @if($canEdit && $approvalState !== 'approved')
            @if($outputsBlocked)
                <p class="text-sm text-gray-600 mt-4">Add Full MRV for this site and year first: at or above 25,000 t the workbook needs the full monitoring plan.</p>
            @elseif(!$template)
                <p class="text-sm text-gray-600 mt-4">Upload the blank EAD template first.</p>
            @elseif(!$facility->exists)
                <p class="text-sm text-gray-600 mt-4">Save the facility details below first.</p>
            @else
                <form method="POST" action="{{ route('reports.ead.approval.request', $location->id) }}" class="mt-4 grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
                    @csrf
                    <input type="hidden" name="year" value="{{ $year }}">
                    <div>
                        <label class="{{ $label }}" for="approver_name">Approver's name</label>
                        <input id="approver_name" name="approver_name" required value="{{ old('approver_name', trim(($contact['first_name'] ?? '') . ' ' . ($contact['surname'] ?? ''))) }}" class="{{ $input }}">
                    </div>
                    <div>
                        <label class="{{ $label }}" for="approver_email">Email</label>
                        <input id="approver_email" name="approver_email" type="email" required value="{{ old('approver_email', $contact['email'] ?? '') }}" class="{{ $input }}">
                    </div>
                    <div>
                        <label class="{{ $label }}" for="approver_job_title">Job title</label>
                        <input id="approver_job_title" name="approver_job_title" value="{{ old('approver_job_title', $contact['job_title'] ?? '') }}" class="{{ $input }}">
                    </div>
                    <button type="submit" class="btn btn-primary">{{ $approval ? 'Send again for approval' : 'Send for approval' }}</button>
                </form>
                <p class="text-xs text-gray-500 mt-2">Sends the workbook for {{ $year }} exactly as it is now. Sending again withdraws any earlier open link.</p>
            @endif
        @endif
    </div></div>

    @include('ead.partials.verifier-access')

    <form method="POST" action="{{ route('reports.ead.facility.update', $location->id) }}">
        @csrf
        @method('PUT')
        <input type="hidden" name="year" value="{{ $year }}">

        @unless($canEdit)
            <div class="bg-gray-50 border border-gray-200 text-gray-700 px-4 py-3 rounded-lg mb-6 text-sm">You can view these details; editing needs permission to edit locations.</div>
        @endunless

        <div class="card mb-6"><div class="card-body">
            <h4 class="font-semibold text-gray-900">Facility identifiers <span class="text-xs font-normal text-gray-500">· sheet 2c1</span></h4>
            <p class="text-xs text-gray-500 mb-4">Company name comes from your company profile ({{ $company->name }}).</p>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                @foreach([
                    'facility_name' => 'Facility name, as on the environmental permit',
                    'group_parent' => 'Group / parent entity (if any)',
                    'economic_licence_no' => 'Economic licence number',
                    'environmental_permit_no' => 'Environmental permit number',
                    'facility_address' => 'Facility address',
                    'coordinates' => 'Coordinates of the main entrance (latitude, longitude)',
                ] as $field => $text)
                    <div>
                        <label class="{{ $label }}" for="{{ $field }}">{{ $text }}</label>
                        <input id="{{ $field }}" name="{{ $field }}" value="{{ old($field, $facility->{$field}) }}" class="{{ $input }}" {{ $disabled }}
                               @if($field === 'coordinates') placeholder="24.3412, 54.5023" @endif>
                    </div>
                @endforeach
                <div class="md:col-span-2">
                    <label class="{{ $label }}" for="description">Description of the facility and its activities</label>
                    <textarea id="description" name="description" rows="5" class="{{ $input }}" {{ $disabled }}
                              placeholder="Where the facility is on the site, what it does, the main equipment (e.g. 2 × 1 MW standby diesel generators, 3 gas-fired boilers, 12 forklifts), and any part not operated by you.">{{ old('description', $facility->description) }}</textarea>
                </div>
            </div>
        </div></div>

        <div class="card mb-6"><div class="card-body">
            <h4 class="font-semibold text-gray-900 mb-4">Contacts for the monitoring plan <span class="text-xs font-normal text-gray-500">· sheet 2c1</span></h4>
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                @foreach($contacts as $group => $title)
                    <div>
                        <p class="text-sm font-medium text-gray-800 mb-2">{{ $title }}</p>
                        <div class="grid grid-cols-2 gap-3">
                            @foreach(EadReference::CONTACT_FIELDS as $field => $text)
                                <div class="{{ in_array($field, ['organisation', 'email'], true) ? 'col-span-2' : '' }}">
                                    <label class="{{ $label }}" for="{{ $group }}_{{ $field }}">{{ $text }}</label>
                                    <input id="{{ $group }}_{{ $field }}" name="{{ $group }}[{{ $field }}]" value="{{ old("{$group}.{$field}", ($facility->{$group} ?? [])[$field] ?? '') }}"
                                           type="{{ $field === 'email' ? 'email' : 'text' }}" class="{{ $input }}" {{ $disabled }}>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </div></div>

        <div class="card mb-6"><div class="card-body">
            <h4 class="font-semibold text-gray-900 mb-4">Sector and activity <span class="text-xs font-normal text-gray-500">· sheet 2c2 (a)</span></h4>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="{{ $label }}" for="covered_sector">EAD covered sector</label>
                    <select id="covered_sector" name="covered_sector" class="{{ $input }}" {{ $disabled }}>
                        <option value="">Choose…</option>
                        @foreach(EadReference::COVERED_SECTORS as $value => $text)
                            <option value="{{ $value }}" @selected(old('covered_sector', $facility->covered_sector) === $value)>{{ $text }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="{{ $label }}" for="operational_status">Status</label>
                    <select id="operational_status" name="operational_status" class="{{ $input }}" {{ $disabled }}>
                        @foreach(EadReference::OPERATIONAL_STATUSES as $value => $text)
                            <option value="{{ $value }}" @selected(old('operational_status', $facility->operational_status ?? 'operating') === $value)>{{ $text }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="{{ $label }}" for="operations_started_on">Operations started on (new sites)</label>
                    <input id="operations_started_on" type="date" name="operations_started_on" value="{{ old('operations_started_on', $facility->operations_started_on?->format('Y-m-d')) }}" class="{{ $input }}" {{ $disabled }}>
                </div>
                <div>
                    <label class="{{ $label }}" for="business_sector">Primary business sector (EAD list)</label>
                    <select id="business_sector" name="business_sector" class="{{ $input }}" {{ $disabled }}>
                        <option value="">Choose…</option>
                        @foreach(EadReference::BUSINESS_SECTORS as $value)
                            <option value="{{ $value }}" @selected(old('business_sector', $facility->business_sector) === $value)>{{ $value }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="{{ $label }}" for="business_sector_other">If "Other", which</label>
                    <input id="business_sector_other" name="business_sector_other" value="{{ old('business_sector_other', $facility->business_sector_other) }}" class="{{ $input }}" {{ $disabled }}>
                </div>
                <div>
                    <label class="{{ $label }}" for="primary_activity">Primary activity (EAD list)</label>
                    <select id="primary_activity" name="primary_activity" class="{{ $input }}" {{ $disabled }}>
                        <option value="">Choose…</option>
                        @foreach(EadReference::PRIMARY_ACTIVITIES as $value)
                            <option value="{{ $value }}" @selected(old('primary_activity', $facility->primary_activity) === $value)>{{ $value }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="{{ $label }}" for="methane_occurs">Do methane emissions occur at the facility?</label>
                    @php($methane = old('methane_occurs', $facility->methane_occurs === null ? '' : (int) $facility->methane_occurs))
                    <select id="methane_occurs" name="methane_occurs" class="{{ $input }}" {{ $disabled }}>
                        <option value="" @selected($methane === '')>Choose…</option>
                        <option value="1" @selected((string) $methane === '1')>Yes — leaks, venting or process methane (sheet 3g applies)</option>
                        <option value="0" @selected((string) $methane === '0')>No — only trace CH₄ from burning fuel</option>
                    </select>
                </div>
            </div>
        </div></div>

        <div class="card mb-6"><div class="card-body">
            <h4 class="font-semibold text-gray-900">Products <span class="text-xs font-normal text-gray-500">· sheet 2c2 (b), up to {{ EadReference::MAX_PRODUCTS }}</span></h4>
            <p class="text-xs text-gray-500 mb-3">Pick from EAD's list; a site that makes nothing (an office, hospital or warehouse) can use "Other" and describe its service in the process column. Save to get more empty rows.</p>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-xs text-gray-500">
                            <th class="pr-2 pb-1 font-medium">ID</th>
                            <th class="pr-2 pb-1 font-medium">Product category</th>
                            <th class="pr-2 pb-1 font-medium">Production process</th>
                            <th class="pr-2 pb-1 font-medium">Capacity</th>
                            <th class="pr-2 pb-1 font-medium">Unit</th>
                            <th class="pr-2 pb-1 font-medium">Actual {{ $year }}</th>
                            <th class="pr-2 pb-1 font-medium">Unit</th>
                            <th class="pr-2 pb-1 font-medium">Energy emissions</th>
                            <th class="pb-1 font-medium">Process emissions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @for($i = 0; $i < $productRows; $i++)
                            @php($p = $products[$i] ?? [])
                            <tr>
                                <td class="pr-2 py-1 text-gray-500">P{{ sprintf('%02d', $i + 1) }}</td>
                                <td class="pr-2 py-1">
                                    <select name="products[{{ $i }}][category]" class="{{ $input }}" {{ $disabled }}>
                                        <option value="">—</option>
                                        @foreach(EadReference::PRODUCT_CATEGORIES as $value)
                                            <option value="{{ $value }}" @selected(($p['category'] ?? null) === $value)>{{ $value }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td class="pr-2 py-1"><input name="products[{{ $i }}][process]" value="{{ $p['process'] ?? '' }}" class="{{ $input }}" {{ $disabled }}></td>
                                <td class="pr-2 py-1"><input name="products[{{ $i }}][capacity]" value="{{ $p['capacity'] ?? '' }}" inputmode="decimal" class="{{ $input }} w-24" {{ $disabled }}></td>
                                <td class="pr-2 py-1"><input name="products[{{ $i }}][capacity_unit]" value="{{ $p['capacity_unit'] ?? '' }}" class="{{ $input }} w-20" {{ $disabled }}></td>
                                <td class="pr-2 py-1"><input name="products[{{ $i }}][actual]" value="{{ $p['actual'] ?? '' }}" inputmode="decimal" class="{{ $input }} w-24" {{ $disabled }}></td>
                                <td class="pr-2 py-1"><input name="products[{{ $i }}][actual_unit]" value="{{ $p['actual_unit'] ?? '' }}" class="{{ $input }} w-20" {{ $disabled }}></td>
                                <td class="pr-2 py-1 text-center">
                                    <input type="hidden" name="products[{{ $i }}][energy_emissions]" value="0">
                                    <input type="checkbox" name="products[{{ $i }}][energy_emissions]" value="1" @checked($p['energy_emissions'] ?? true) {{ $disabled }}>
                                </td>
                                <td class="py-1 text-center">
                                    <input type="hidden" name="products[{{ $i }}][process_emissions]" value="0">
                                    <input type="checkbox" name="products[{{ $i }}][process_emissions]" value="1" @checked($p['process_emissions'] ?? false) {{ $disabled }}>
                                </td>
                            </tr>
                        @endfor
                    </tbody>
                </table>
            </div>
        </div></div>

        <div class="card mb-6"><div class="card-body">
            <h4 class="font-semibold text-gray-900">Explanations <span class="text-xs font-normal text-gray-500">· guidance tab and 2c2 (c)</span></h4>
            <p class="text-xs text-gray-500 mb-4">Leave a box empty to use the text MENetZero writes from your data (shown greyed out). Type your own to replace it.</p>
            <div class="space-y-4">
                <div>
                    <label class="{{ $label }}" for="threshold_explanation">Why the facility is below the threshold or out of scope (guidance tab)</label>
                    <textarea id="threshold_explanation" name="threshold_explanation" rows="5" class="{{ $input }}" {{ $disabled }}
                              placeholder="{{ $thresholdText ?? 'Not written for a facility at or above 25,000 tCO₂e: the full workbook applies instead.' }}">{{ old('threshold_explanation', $facility->threshold_explanation) }}</textarea>
                </div>
                <div>
                    <label class="{{ $label }}" for="electric_explanation">Fully electric sites: how electricity is used and where it comes from (guidance tab)</label>
                    <textarea id="electric_explanation" name="electric_explanation" rows="3" class="{{ $input }}" {{ $disabled }}
                              placeholder="E.g. All process equipment, chillers and lighting run on grid electricity from TAQA Distribution; the only fuel burned on site is diesel for one standby generator tested monthly.">{{ old('electric_explanation', $facility->electric_explanation) }}</textarea>
                </div>
                <div>
                    <label class="{{ $label }}" for="estimate_justification">Basis for the estimated annual emissions (2c2 (c))</label>
                    <textarea id="estimate_justification" name="estimate_justification" rows="5" class="{{ $input }}" {{ $disabled }}
                              placeholder="{{ $justificationText }}">{{ old('estimate_justification', $facility->estimate_justification) }}</textarea>
                </div>
            </div>
        </div></div>

        @if($canEdit)
            <div class="flex justify-end mb-8">
                <button type="submit" class="btn btn-primary">Save facility details</button>
            </div>
        @endif
    </form>
</div>
@endsection
