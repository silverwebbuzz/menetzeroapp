{{--
    A read bill: headline figures, warnings, the original beside the editable
    values, and the approve form. Shared by /bill_test (client test links)
    and /smart-inputs (public demo).

    Expects $upload, $data, $calc, $categories, $units, $emirates and the URLs
    $fileUrl, $retryUrl, $reviewUrl. $demo drops the reviewer name and the
    Reject button, which mean nothing to a demo visitor.

    In the app (/bills), $saveTo adds the location and fiscal year the bill
    is saved into; it holds locations, location_id, fiscal_year and savable
    (the lines approving would write). $sidePanel, a view name, replaces the
    form once the bill can no longer be edited ($readOnly).
--}}
@php
    $demo = $demo ?? false;
    $saveTo = $saveTo ?? null;
    $readOnly = $readOnly ?? false;
    $scopeStyles = [
        'Scope 1' => 'bg-orange-100 text-orange-800',
        'Scope 2' => 'bg-sky-100 text-sky-800',
        'Scope 3' => 'bg-violet-100 text-violet-800',
    ];
    $lineStatus = [
        'calculated' => null,
        'no_factor' => 'No matching emission factor',
        'no_quantity' => 'No quantity read',
        'scope3_not_calculated' => 'Scope 3 · not calculated here',
        'needs_review' => 'Needs manual classification',
    ];
    $confidenceStyles = ['high' => 'text-green-700', 'medium' => 'text-amber-700', 'low' => 'text-red-700'];
    $categoryLabels = collect(\App\Services\Bills\BillEmissionCalculator::CATEGORIES)->map(fn ($c) => $c['label']);
    $unitLabels = ['kWh' => 'kWh', 'MWh' => 'MWh', 'IG' => 'Imperial gallons', 'US_gallons' => 'US gallons', 'litres' => 'Litres',
                   'm3' => 'm³', 'kg' => 'kg', 'tonnes' => 'Tonnes', 'TRh' => 'Ton-hours (TRh)', 'other' => 'Other'];
    $calcLines = collect($calc['lines'] ?? [])->keyBy('index');
    $fmt = fn ($n, $d = 2) => $n === null ? '–' : number_format((float) $n, $d);
    $date = fn ($d) => $d ? \Carbon\Carbon::parse($d)->format('d M Y') : '–';
@endphp

@if (($upload->status === 'failed' || $upload->status === 'pending') && !$readOnly)
    <div class="mt-6 rounded-xl border border-red-200 bg-red-50 p-5">
        <p class="text-sm font-medium text-red-800">{{ $upload->error ?? 'This bill has not been read yet.' }}</p>
        <p class="mt-1 text-sm text-red-700">The file is saved. You can try reading it again.</p>
        @if ($errors->has('bill'))
            <p class="mt-2 text-sm text-red-700">{{ $errors->first('bill') }}</p>
        @endif
        <form method="POST" action="{{ $retryUrl }}" class="mt-4" onsubmit="this.querySelector('button').disabled=true; this.querySelector('button').textContent='Reading…';">
            @csrf
            <button class="rounded-md bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700">Try again</button>
        </form>
    </div>
@endif

@if ($data)
    {{-- Headline figures --}}
    <div class="mt-6 grid grid-cols-2 md:grid-cols-4 gap-3">
        <div class="rounded-xl bg-white border border-slate-200 p-4">
            <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Total emissions</p>
            <p class="mt-1 text-2xl font-semibold text-slate-900">{{ $fmt($calc['totals']['total_kg'] ?? 0, 1) }} <span class="text-sm font-normal text-slate-500">kg CO₂e</span></p>
            <p class="text-xs text-slate-500">{{ $fmt(($calc['totals']['total_kg'] ?? 0) / 1000, 3) }} t CO₂e</p>
        </div>
        <div class="rounded-xl bg-white border border-slate-200 p-4">
            <p class="text-xs font-medium uppercase tracking-wide text-orange-700">Scope 1</p>
            <p class="mt-1 text-2xl font-semibold text-slate-900">{{ $fmt($calc['totals']['Scope 1'] ?? 0, 1) }} <span class="text-sm font-normal text-slate-500">kg</span></p>
            <p class="text-xs text-slate-500">Fuel burned on site / in vehicles</p>
        </div>
        <div class="rounded-xl bg-white border border-slate-200 p-4">
            <p class="text-xs font-medium uppercase tracking-wide text-sky-700">Scope 2</p>
            <p class="mt-1 text-2xl font-semibold text-slate-900">{{ $fmt($calc['totals']['Scope 2'] ?? 0, 1) }} <span class="text-sm font-normal text-slate-500">kg</span></p>
            <p class="text-xs text-slate-500">Purchased electricity / cooling</p>
        </div>
        <div class="rounded-xl bg-white border border-slate-200 p-4">
            <p class="text-xs font-medium uppercase tracking-wide text-violet-700">Water</p>
            <p class="mt-1 text-2xl font-semibold text-slate-900">{{ $fmt($calc['water_m3'] ?? null, 1) }} <span class="text-sm font-normal text-slate-500">m³</span></p>
            <p class="text-xs text-slate-500">Scope 3 · GRI 303 withdrawal</p>
        </div>
    </div>

    @if (!empty($data['warnings']))
        <div class="mt-6 rounded-xl border border-amber-200 bg-amber-50 p-4">
            <p class="text-sm font-semibold text-amber-900">Check before approving</p>
            <ul class="mt-2 list-disc pl-5 text-sm text-amber-900 space-y-1">
                @foreach ($data['warnings'] as $warning)
                    <li>{{ $warning }}</li>
                @endforeach
            </ul>
        </div>
    @endif
@endif

<div class="mt-6 grid lg:grid-cols-5 gap-6">
    {{-- Original document --}}
    <section class="lg:col-span-2">
        <div class="rounded-xl bg-white border border-slate-200 overflow-hidden">
            <div class="flex items-center justify-between px-4 py-2 border-b border-slate-100">
                <span class="text-sm font-medium text-slate-700">Original</span>
                <a href="{{ $fileUrl }}" target="_blank" class="text-xs text-green-700 hover:underline">Open in new tab</a>
            </div>
            @if ($upload->isImage())
                <img src="{{ $fileUrl }}" alt="Uploaded bill" class="w-full">
            @else
                <iframe src="{{ $fileUrl }}" class="w-full h-[720px]" title="Uploaded bill"></iframe>
            @endif
        </div>
    </section>

    {{-- Extracted values, editable --}}
    @if ($readOnly && ($sidePanel ?? null))
        <section class="lg:col-span-3">
            @include($sidePanel)
        </section>
    @elseif ($data && $upload->canReview() && !$readOnly)
        <section class="lg:col-span-3">
            {{-- @csrf goes last: as the first child it would take space-y's top margin off the first card. --}}
            <form method="POST" action="{{ $reviewUrl }}" class="space-y-6">
                @if ($errors->any() && !$errors->has('bill'))
                    <div class="rounded-md bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>
                @endif

                <div class="rounded-xl bg-white border border-slate-200 p-5">
                    <div class="flex items-center justify-between">
                        <h2 class="text-base font-semibold text-slate-900">Bill details</h2>
                        <span class="text-xs {{ $confidenceStyles[$data['overall_confidence'] ?? ''] ?? 'text-slate-500' }}">
                            AI confidence: {{ $data['overall_confidence'] ?? '–' }}
                        </span>
                    </div>
                    <div class="mt-4 grid sm:grid-cols-2 gap-4 text-sm">
                        <label class="block">
                            <span class="text-slate-500">Supplier</span>
                            <input name="supplier_name" value="{{ old('supplier_name', $data['supplier_name'] ?? '') }}" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5">
                        </label>
                        <label class="block">
                            <span class="text-slate-500">Emirate (selects the grid factor)</span>
                            <select name="supplier_emirate" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5">
                                @foreach ($emirates as $emirate)
                                    <option value="{{ $emirate }}" @selected(old('supplier_emirate', $data['supplier_emirate'] ?? 'unknown') === $emirate)>{{ $emirate === 'unknown' ? 'Unknown (UAE average)' : $emirate }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="block">
                            <span class="text-slate-500">Account number</span>
                            <input name="account_number" value="{{ old('account_number', $data['account_number'] ?? '') }}" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5">
                        </label>
                        <label class="block">
                            <span class="text-slate-500">Total amount ({{ $data['currency'] ?? 'AED' }})</span>
                            <input name="total_amount" type="number" step="any" value="{{ old('total_amount', $data['total_amount'] ?? '') }}" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5">
                        </label>
                        <label class="block">
                            <span class="text-slate-500">Period from</span>
                            <input name="period_start" type="date" value="{{ old('period_start', $data['period_start'] ?? '') }}" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5">
                        </label>
                        <label class="block">
                            <span class="text-slate-500">Period to</span>
                            <input name="period_end" type="date" value="{{ old('period_end', $data['period_end'] ?? '') }}" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5">
                        </label>
                    </div>
                    <dl class="mt-4 grid sm:grid-cols-2 gap-x-4 gap-y-2 text-sm border-t border-slate-100 pt-4">
                        <div><dt class="inline text-slate-500">Customer:</dt> <dd class="inline">{{ $data['customer_name'] ?? '–' }}</dd></div>
                        <div><dt class="inline text-slate-500">Premise no.:</dt> <dd class="inline">{{ $data['premise_number'] ?? '–' }}</dd></div>
                        <div><dt class="inline text-slate-500">Invoice no.:</dt> <dd class="inline">{{ $data['invoice_number'] ?? '–' }}</dd></div>
                        <div><dt class="inline text-slate-500">Issue date:</dt> <dd class="inline">{{ $date($data['issue_date'] ?? null) }}</dd></div>
                        <div><dt class="inline text-slate-500">VAT:</dt> <dd class="inline">{{ $fmt($data['vat_amount'] ?? null) }}</dd></div>
                        <div><dt class="inline text-slate-500">Reporting year:</dt> <dd class="inline">{{ $calc['reporting_year'] ?? '–' }}</dd></div>
                        <div class="sm:col-span-2"><dt class="inline text-slate-500">Address:</dt> <dd class="inline">{{ $data['service_address'] ?? '–' }}</dd></div>
                    </dl>
                </div>

                <div class="rounded-xl bg-white border border-slate-200 p-5">
                    <h2 class="text-base font-semibold text-slate-900">Consumption and emissions</h2>
                    @if (empty($data['lines']))
                        <p class="mt-3 text-sm text-slate-500">No consumption lines were found on this document.</p>
                    @endif

                    <div class="mt-4 space-y-4">
                        @foreach ($data['lines'] ?? [] as $i => $line)
                            @php $result = $calcLines->get($i); @endphp
                            <div class="rounded-lg border border-slate-200 p-4">
                                <div class="flex flex-wrap items-center gap-2">
                                    @if ($result && $result['scope'])
                                        <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $scopeStyles[$result['scope']] ?? 'bg-slate-100' }}">{{ $result['scope'] }}</span>
                                    @endif
                                    <span class="text-sm font-medium text-slate-800">{{ $line['description'] ?? '' }}</span>
                                    @if (!empty($line['meter_number']))
                                        <span class="text-xs text-slate-500">Meter {{ $line['meter_number'] }}</span>
                                    @endif
                                    <span class="ml-auto text-xs {{ $confidenceStyles[$line['confidence'] ?? ''] ?? '' }}">{{ $line['confidence'] ?? '' }} confidence</span>
                                </div>

                                <div class="mt-3 grid grid-cols-2 sm:grid-cols-4 gap-3 text-sm">
                                    <label class="block col-span-2 sm:col-span-1">
                                        <span class="text-xs text-slate-500">Type</span>
                                        <select name="lines[{{ $i }}][category]" class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5">
                                            @foreach ($categories as $category)
                                                <option value="{{ $category }}" @selected(($line['category'] ?? '') === $category)>{{ $categoryLabels[$category] ?? $category }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <label class="block">
                                        <span class="text-xs text-slate-500">Quantity</span>
                                        <input name="lines[{{ $i }}][quantity]" type="number" step="any" value="{{ $line['quantity'] ?? '' }}" class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5">
                                    </label>
                                    <label class="block">
                                        <span class="text-xs text-slate-500">Unit <span class="text-slate-400">(printed: {{ $line['unit_as_printed'] ?? '–' }})</span></span>
                                        <select name="lines[{{ $i }}][unit]" class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5">
                                            @foreach ($units as $unit)
                                                <option value="{{ $unit }}" @selected(($line['unit'] ?? '') === $unit)>{{ $unitLabels[$unit] ?? $unit }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <div>
                                        <span class="text-xs text-slate-500">Emissions</span>
                                        <p class="mt-1.5 font-semibold text-slate-900">
                                            {{ $result && $result['co2e_kg'] !== null ? $fmt($result['co2e_kg'], 1).' kg CO₂e' : '–' }}
                                        </p>
                                    </div>
                                </div>

                                <div class="mt-3 text-xs text-slate-500 space-y-1">
                                    @if (isset($line['previous_reading']) || isset($line['current_reading']))
                                        <p>Readings: {{ $fmt($line['previous_reading'] ?? null, 0) }} → {{ $fmt($line['current_reading'] ?? null, 0) }}{{ !empty($line['is_estimated_reading']) ? ' (estimated)' : '' }}</p>
                                    @endif
                                    @if (isset($line['amount']))
                                        <p>Charge: {{ $fmt($line['amount']) }} {{ $data['currency'] ?? '' }}</p>
                                    @endif
                                    @if ($result)
                                        <p>{{ $result['scope_note'] }}</p>
                                        @if ($result['factor'])
                                            <p>Factor: {{ rtrim(rtrim(number_format($result['factor']['value'], 6), '0'), '.') }} kg CO₂e / {{ $result['factor']['unit'] }}
                                               · {{ $result['factor']['region'] }}{{ $result['factor']['year'] ? ' '.$result['factor']['year'] : '' }}
                                               · {{ $result['factor']['reference'] ?? $result['factor']['standard'] }}</p>
                                            @if ($result['calc_unit'] !== $result['unit'])
                                                <p>Calculated on {{ $fmt($result['calc_quantity'], 3) }} {{ $result['calc_unit'] }}</p>
                                            @endif
                                        @endif
                                        @if ($result['water_m3'] !== null)
                                            <p>Water withdrawal: {{ $fmt($result['water_m3'], 3) }} m³</p>
                                        @endif
                                        @if ($lineStatus[$result['status']] ?? null)
                                            <p class="font-medium text-amber-700">{{ $lineStatus[$result['status']] }}</p>
                                        @endif
                                        @foreach ($result['notes'] as $note)
                                            <p class="text-amber-700">{{ $note }}</p>
                                        @endforeach
                                    @endif
                                    <label class="inline-flex items-center gap-1.5 pt-1 text-slate-500">
                                        <input type="checkbox" name="lines[{{ $i }}][remove]" value="1" class="rounded border-slate-300"> Remove this line
                                    </label>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="rounded-xl bg-white border border-slate-200 p-5 space-y-4">
                    <h2 class="text-base font-semibold text-slate-900">{{ $saveTo ? 'Check and save to your emissions' : 'Check and approve' }}</h2>
                    @if ($saveTo)
                        <div class="grid sm:grid-cols-2 gap-4 text-sm">
                            <label class="block">
                                <span class="text-slate-500">Location</span>
                                <select name="location_id" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5">
                                    <option value="">Choose…</option>
                                    @foreach ($saveTo['locations'] as $location)
                                        <option value="{{ $location->id }}" @selected((int) old('location_id', $saveTo['location_id']) === $location->id)>{{ $location->name }}{{ $location->city ? ' · '.$location->city : '' }}</option>
                                    @endforeach
                                </select>
                                @if ($saveTo['locations']->isEmpty())
                                    <span class="mt-1 block text-xs text-amber-700">Add a location first, under Locations &amp; boundaries.</span>
                                @endif
                            </label>
                            <label class="block">
                                <span class="text-slate-500">Fiscal year</span>
                                <input name="fiscal_year" type="number" min="2000" max="2100" value="{{ old('fiscal_year', $saveTo['fiscal_year']) }}" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5">
                            </label>
                        </div>
                        @php
                            $savableIdx = collect($saveTo['savable'])->pluck('index')->all();
                            $notSaved = collect($calc['lines'] ?? [])->reject(fn ($l) => in_array($l['index'], $savableIdx, true));
                        @endphp
                        <div class="rounded-lg bg-slate-50 px-4 py-3 text-sm text-slate-700">
                            @if (count($saveTo['savable']))
                                <p>Approving saves <strong>{{ count($saveTo['savable']) }} {{ count($saveTo['savable']) === 1 ? 'entry' : 'entries' }}</strong>
                                   ({{ $fmt(collect($saveTo['savable'])->sum('co2e_kg'), 1) }} kg CO₂e), each with this bill attached as evidence.</p>
                            @else
                                <p class="text-amber-800">Nothing on this bill can be saved as emissions yet. Fix the lines above, or reject the bill.</p>
                            @endif
                            @if ($notSaved->isNotEmpty())
                                <p class="mt-1 text-xs text-slate-500">Not saved: {{ $notSaved->map(fn ($l) => $l['label'])->unique()->implode(', ') }} (no emission factor applies).</p>
                            @endif
                        </div>
                    @endif
                    <div class="grid sm:grid-cols-2 gap-4 text-sm">
                        @unless ($demo || $saveTo)
                            <label class="block">
                                <span class="text-slate-500">Your name</span>
                                <input name="reviewer_name" value="{{ old('reviewer_name', $upload->reviewer_name) }}" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5">
                            </label>
                        @endunless
                        <label class="block sm:col-span-2">
                            @if ($demo)
                                <span class="text-slate-500">Anything we read wrong? <span class="text-slate-400">(optional, helps us improve)</span></span>
                            @else
                                <span class="text-slate-500">Notes <span class="text-slate-400">(what was wrong, if anything)</span></span>
                            @endif
                            <textarea name="review_notes" rows="2" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5">{{ old('review_notes', $upload->review_notes) }}</textarea>
                        </label>
                    </div>
                    <div class="flex flex-wrap gap-3">
                        <button name="action" value="save" class="rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Save and recalculate</button>
                        <button name="action" value="approve" class="rounded-md bg-green-600 px-4 py-2 text-sm font-semibold text-white hover:bg-green-700">{{ $saveTo ? 'Approve and save' : 'Approve' }}</button>
                        @unless ($demo)
                            <button name="action" value="reject" class="rounded-md border border-red-200 bg-white px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50">Reject</button>
                        @endunless
                    </div>
                    @if ($upload->reviewed_at && !$demo)
                        <p class="text-xs text-slate-500">Last reviewed {{ $upload->reviewed_at->format('d M Y, H:i') }}{{ $upload->reviewer_name ? ' by '.$upload->reviewer_name : '' }}.</p>
                    @endif
                </div>
                @csrf
            </form>
        </section>
    @endif
</div>
