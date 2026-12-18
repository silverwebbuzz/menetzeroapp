@extends('admin.layouts.app')

@section('title', ($ai['supplier_name'] ?? $upload->original_name) . ' | Bill')
@section('page-title', 'Uploaded bill')

@php
    $fields = [
        'Supplier' => 'supplier_name', 'Emirate' => 'supplier_emirate', 'Customer' => 'customer_name',
        'Account no.' => 'account_number', 'Premise no.' => 'premise_number', 'Invoice no.' => 'invoice_number',
        'Issue date' => 'issue_date', 'Period from' => 'period_start', 'Period to' => 'period_end',
        'Total amount' => 'total_amount', 'VAT' => 'vat_amount', 'Currency' => 'currency',
        'Document type' => 'document_type', 'AI confidence' => 'overall_confidence',
    ];
    $show = fn ($v) => $v === null || $v === '' ? '–' : (is_float($v) || is_int($v) ? rtrim(rtrim(number_format($v, 3, '.', ','), '0'), '.') : (string) $v);
    $differs = fn ($a, $b) => $reviewed !== null && (string) ($a ?? '') !== (string) ($b ?? '');
    $calcLines = collect($calc['lines'] ?? [])->keyBy('index');
@endphp

@section('content')
    <a href="{{ $upload->smartInputLead ? route('admin.smart-inputs.show', $upload->smartInputLead) : route('admin.smart-inputs.index') }}" class="text-sm text-gray-500 hover:text-gray-700">
        ← {{ $upload->smartInputLead ? $upload->smartInputLead->name . ', ' . $upload->smartInputLead->company_name : 'Smart inputs leads' }}
    </a>

    <div class="mt-3 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h2 class="text-xl font-semibold text-gray-900">{{ $ai['supplier_name'] ?? $upload->original_name }}</h2>
            <p class="text-sm text-gray-500">
                {{ $upload->original_name }} · {{ number_format($upload->size_bytes / 1024) }} KB · uploaded {{ $upload->created_at->format('d M Y, H:i') }}
                @if ($upload->link) · test link “{{ $upload->link->name }}” @endif
            </p>
        </div>
        <div class="flex flex-wrap gap-2 text-xs">
            <span class="rounded-full bg-gray-100 px-3 py-1 text-gray-700">{{ ucfirst($upload->status) }}</span>
            @if ($reviewed)<span class="rounded-full bg-blue-100 px-3 py-1 text-blue-800">corrected by {{ $upload->reviewer_name ?: 'reviewer' }}</span>@endif
            @if ($upload->removed_by_uploader_at)<span class="rounded-full bg-gray-100 px-3 py-1 text-gray-600">removed by visitor {{ $upload->removed_by_uploader_at->format('d M') }}</span>@endif
        </div>
    </div>

    @if ($upload->error)
        <div class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $upload->error }}</div>
    @endif

    <div class="mt-6 grid lg:grid-cols-5 gap-6">
        <div class="lg:col-span-2 bg-white shadow rounded-lg overflow-hidden">
            <div class="flex items-center justify-between px-4 py-2 border-b border-gray-200">
                <span class="text-sm font-medium text-gray-700">Original</span>
                <a href="{{ route('admin.smart-inputs.file', $upload) }}" target="_blank" class="text-xs text-purple-600 hover:underline">Open in new tab</a>
            </div>
            @if ($upload->isImage())
                <img src="{{ route('admin.smart-inputs.file', $upload) }}" alt="Uploaded bill" class="w-full">
            @else
                <iframe src="{{ route('admin.smart-inputs.file', $upload) }}" class="w-full h-[760px]" title="Uploaded bill"></iframe>
            @endif
        </div>

        <div class="lg:col-span-3 space-y-6">
            {{-- Header fields: what the AI read against the final version --}}
            <div class="bg-white shadow rounded-lg">
                <div class="px-4 py-3 border-b border-gray-200 flex items-center justify-between">
                    <h3 class="font-medium text-gray-900">Bill details</h3>
                    @if ($reviewed)<span class="text-xs text-gray-500">Changed values are highlighted</span>@endif
                </div>
                <table class="min-w-full text-sm">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-2 text-left font-medium text-gray-500 w-40">Field</th>
                            <th class="px-4 py-2 text-left font-medium text-gray-500">AI read</th>
                            @if ($reviewed)<th class="px-4 py-2 text-left font-medium text-gray-500">After review</th>@endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($fields as $label => $key)
                            @php $changed = $differs($ai[$key] ?? null, $reviewed[$key] ?? null); @endphp
                            <tr class="{{ $changed ? 'bg-amber-50' : '' }}">
                                <td class="px-4 py-1.5 text-gray-500">{{ $label }}</td>
                                <td class="px-4 py-1.5 {{ $changed ? 'text-red-700 line-through' : '' }}">{{ $show($ai[$key] ?? null) }}</td>
                                @if ($reviewed)<td class="px-4 py-1.5 {{ $changed ? 'font-semibold text-green-800' : 'text-gray-500' }}">{{ $show($reviewed[$key] ?? null) }}</td>@endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Lines --}}
            @foreach (array_filter(['AI read' => $ai['lines'] ?? null, 'After review (used for the result below)' => $reviewed['lines'] ?? null], fn ($l) => $l !== null) as $title => $lines)
                <div class="bg-white shadow rounded-lg">
                    <div class="px-4 py-3 border-b border-gray-200"><h3 class="font-medium text-gray-900">Lines · {{ $title }}</h3></div>
                    <table class="min-w-full text-sm">
                        <thead class="bg-gray-50">
                            <tr>
                                @foreach (['Description', 'Category', 'Quantity', 'Unit (printed)', 'Readings', 'Amount', 'Confidence'] as $h)
                                    <th class="px-3 py-2 text-left font-medium text-gray-500">{{ $h }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($lines as $line)
                                <tr>
                                    <td class="px-3 py-1.5">{{ $line['description'] ?? '–' }}</td>
                                    <td class="px-3 py-1.5">{{ $line['category'] ?? '–' }}</td>
                                    <td class="px-3 py-1.5">{{ $show($line['quantity'] ?? null) }}</td>
                                    <td class="px-3 py-1.5">{{ $line['unit'] ?? '–' }} <span class="text-gray-400">({{ $line['unit_as_printed'] ?? '–' }})</span></td>
                                    <td class="px-3 py-1.5 text-xs">{{ $show($line['previous_reading'] ?? null) }} → {{ $show($line['current_reading'] ?? null) }}{{ !empty($line['is_estimated_reading']) ? ' est.' : '' }}</td>
                                    <td class="px-3 py-1.5">{{ $show($line['amount'] ?? null) }}</td>
                                    <td class="px-3 py-1.5 text-xs">{{ $line['confidence'] ?? '–' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="px-3 py-3 text-center text-gray-500">No lines.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            @endforeach

            {{-- Result --}}
            <div class="bg-white shadow rounded-lg">
                <div class="px-4 py-3 border-b border-gray-200 flex items-center justify-between">
                    <h3 class="font-medium text-gray-900">Scope and emissions</h3>
                    <span class="text-sm font-semibold text-gray-900">{{ number_format((float) ($calc['totals']['total_kg'] ?? 0), 1) }} kg CO₂e</span>
                </div>
                <table class="min-w-full text-sm">
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($calcLines as $line)
                            <tr>
                                <td class="px-4 py-1.5 w-24">{{ $line['scope'] ?? '–' }}</td>
                                <td class="px-4 py-1.5">{{ $line['description'] ?: $line['category'] }}</td>
                                <td class="px-4 py-1.5">{{ $show($line['quantity']) }} {{ $line['unit'] }}</td>
                                <td class="px-4 py-1.5 text-xs text-gray-600">
                                    @if ($line['factor'])
                                        × {{ $show((float) $line['factor']['value']) }} / {{ $line['factor']['unit'] }} ({{ $line['factor']['region'] }} {{ $line['factor']['year'] }})
                                    @else
                                        {{ str_replace('_', ' ', $line['status']) }}
                                    @endif
                                </td>
                                <td class="px-4 py-1.5 text-right font-medium">
                                    {{ $line['co2e_kg'] !== null ? number_format($line['co2e_kg'], 1) . ' kg' : ($line['water_m3'] !== null ? number_format($line['water_m3'], 2) . ' m³' : '–') }}
                                </td>
                            </tr>
                        @empty
                            <tr><td class="px-4 py-3 text-center text-gray-500">Nothing calculated.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="grid sm:grid-cols-2 gap-6">
                <div class="bg-white shadow rounded-lg p-4 text-sm">
                    <h3 class="font-medium text-gray-900 mb-2">AI warnings and reviewer notes</h3>
                    @forelse ($ai['warnings'] ?? [] as $warning)
                        <p class="text-amber-800">• {{ $warning }}</p>
                    @empty
                        <p class="text-gray-500">No warnings.</p>
                    @endforelse
                    @if ($upload->review_notes)
                        <p class="mt-3 rounded bg-blue-50 px-3 py-2 text-blue-900"><span class="font-medium">{{ $upload->reviewer_name ?: 'Reviewer' }}:</span> {{ $upload->review_notes }}</p>
                    @endif
                </div>
                <div class="bg-white shadow rounded-lg p-4 text-sm">
                    <h3 class="font-medium text-gray-900 mb-2">AI usage</h3>
                    <dl class="grid grid-cols-2 gap-y-1">
                        <dt class="text-gray-500">Model</dt><dd>{{ $upload->model ?? '–' }}</dd>
                        <dt class="text-gray-500">Input tokens</dt><dd>{{ number_format((int) $upload->input_tokens) }}</dd>
                        <dt class="text-gray-500">Cache read</dt><dd>{{ number_format((int) $upload->cache_read_tokens) }}</dd>
                        <dt class="text-gray-500">Output tokens</dt><dd>{{ number_format((int) $upload->output_tokens) }}</dd>
                        <dt class="text-gray-500">Cost</dt><dd>{{ $upload->cost_usd !== null ? '$' . number_format((float) $upload->cost_usd, 4) : '–' }}</dd>
                        <dt class="text-gray-500">Time</dt><dd>{{ $upload->duration_ms ? number_format($upload->duration_ms / 1000, 1) . ' s' : '–' }}</dd>
                    </dl>
                </div>
            </div>
        </div>
    </div>
@endsection
