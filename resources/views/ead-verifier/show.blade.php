<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>EAD MRV report for verification · MENetZero</title>
    @include('layouts.partials.favicon')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = { theme: { extend: { fontFamily: { sans: ['Inter', 'system-ui', 'sans-serif'] } } } };
    </script>
</head>
@php
    $companyName = $link->company->name ?? 'the operator';
    $siteName = $link->location->name ?? 'the facility';
@endphp
<body class="bg-slate-50 text-slate-800 font-sans antialiased">
    <header class="bg-white border-b border-slate-200">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 py-4 flex items-center justify-between gap-4">
            <img src="{{ asset('images/menetzero.svg') }}" alt="MENetZero" class="h-7 w-auto">
            <span class="text-sm text-slate-500">Abu Dhabi EAD MRV · verifier access (read-only)</span>
        </div>
    </header>

    <main class="max-w-4xl mx-auto px-4 sm:px-6 py-8">
        @if (session('error'))
            <div class="mb-6 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ session('error') }}</div>
        @endif

        <h1 class="text-xl font-semibold text-slate-900">EAD MRV report for {{ $siteName }}, {{ $link->year }}</h1>
        <p class="text-sm text-slate-600 mt-1">
            Operator: {{ $companyName }}. Shared with {{ $link->verifier_name }}{{ $link->verifier_organisation ? ', ' . $link->verifier_organisation : '' }}.
        </p>

        @unless($active)
            <div class="mt-6 rounded-lg border border-slate-200 bg-white px-4 py-4">
                <p class="font-semibold">{{ $link->state() === 'revoked' ? 'Access withdrawn' : 'Link expired' }}</p>
                <p class="text-sm mt-1 text-slate-600">
                    @if($link->state() === 'revoked')
                        The operator withdrew this link on {{ $link->revoked_at->format('d M Y') }}.
                    @else
                        This link expired on {{ $link->expires_at->format('d M Y') }}.
                    @endif
                    Ask the operator for a new one if you still need access.
                </p>
            </div>
        @else
            <div class="mt-6 grid sm:grid-cols-4 gap-3">
                @foreach([
                    ['Scope 1 CO₂ + CH₄', number_format($emissions['total_tonnes'], 2) . ' t'],
                    ['CO₂', number_format($emissions['co2_tonnes'], 2) . ' t'],
                    ['CH₄ (AR5, as CO₂e)', number_format($emissions['ch4_tonnes'], 3) . ' t'],
                    ['EAD threshold', $emissions['status'] === 'above' ? 'At or above 25,000 t' : 'Below 25,000 t'],
                ] as [$name, $value])
                    <div class="rounded-lg bg-white border border-slate-200 px-4 py-3">
                        <div class="text-xs text-slate-500">{{ $name }}</div>
                        <div class="text-lg font-semibold tabular-nums">{{ $value }}</div>
                    </div>
                @endforeach
            </div>

            <div class="mt-6 rounded-lg bg-white border border-slate-200 px-4 py-4 space-y-3">
                <p class="text-sm text-slate-700">
                    The current workbook is built from today's data. The evidence pack holds the same workbook, every supporting document and an index.
                    @if($approval)
                        The operator approved the report on {{ $approval->decided_at->format('d M Y') }} ({{ $approval->decided_name }}); that exact file is below too.
                    @endif
                </p>
                <div class="flex flex-wrap gap-2">
                    @if($hasTemplate && !$blocked)
                        <a href="{{ route('ead-verifier.workbook', $token) }}" class="inline-flex items-center rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-700">Download current workbook</a>
                    @endif
                    @if($approval)
                        <a href="{{ route('ead-verifier.approved-workbook', $token) }}" class="inline-flex items-center rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-800 hover:bg-slate-50">Download approved workbook</a>
                    @endif
                    @if($evidence['counts']['entries'] > 0)
                        <a href="{{ route('ead-verifier.evidence', $token) }}" class="inline-flex items-center rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-800 hover:bg-slate-50">Download evidence pack (.zip)</a>
                    @endif
                </div>
                @if($blocked)
                    <p class="text-xs text-amber-800">The workbook is not available: the operator's full monitoring plan for this site and year is not complete.</p>
                @endif
            </div>

            @if($emissions['sources'] !== [])
                <div class="mt-6 rounded-lg bg-white border border-slate-200 px-4 py-4 overflow-x-auto">
                    <h2 class="font-semibold text-slate-900 mb-3">Emission sources and source streams</h2>
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-slate-500 border-b border-slate-200">
                                <th class="py-2 pr-3 font-medium">Source → stream</th>
                                <th class="py-2 pr-3 font-medium text-right">Activity</th>
                                <th class="py-2 font-medium text-right">tCO₂e</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($emissions['sources'] as $i => $source)
                                <tr class="border-b border-slate-100 font-medium">
                                    <td class="py-2 pr-3">S{{ sprintf('%02d', $i + 1) }} · {{ $source['name'] }}</td>
                                    <td></td>
                                    <td class="py-2 text-right tabular-nums">{{ number_format($source['total_tonnes'], 2) }}</td>
                                </tr>
                                @foreach($source['streams'] as $stream)
                                    <tr class="border-b border-slate-50 text-slate-600">
                                        <td class="py-1.5 pr-3 pl-5">{{ $stream['fuel'] }}</td>
                                        <td class="py-1.5 pr-3 text-right tabular-nums">{{ $stream['quantity'] !== null ? number_format($stream['quantity'], 2) . ' ' . $stream['unit'] : '—' }}</td>
                                        <td class="py-1.5 text-right tabular-nums">{{ number_format($stream['tonnes'], 2) }}</td>
                                    </tr>
                                @endforeach
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if($evidence['counts']['entries'] > 0)
                @php $counts = $evidence['counts']; @endphp
                <div class="mt-6 rounded-lg bg-white border border-slate-200 px-4 py-4 overflow-x-auto">
                    <h2 class="font-semibold text-slate-900">Entries and supporting documents</h2>
                    <p class="text-sm text-slate-600 mt-1 mb-3">
                        {{ $counts['entries'] }} {{ Str::plural('entry', $counts['entries']) }} counted · {{ $counts['with_document'] }} with a document
                        @if($counts['missing'] > 0) · <span class="text-red-700 font-medium">{{ $counts['missing'] }} without</span> @endif
                        @if($evidence['coverage_percent'] !== null) · {{ rtrim(rtrim(number_format($evidence['coverage_percent'], 1), '0'), '.') }}% of tonnes backed by a document @endif.
                        The documents are in the evidence pack.
                    </p>
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="text-left text-xs text-slate-500 border-b">
                                <th class="py-2 pr-3">Date / period</th>
                                <th class="py-2 pr-3">Source</th>
                                <th class="py-2 pr-3 text-right">Quantity</th>
                                <th class="py-2 pr-3 text-right">t CO₂e</th>
                                <th class="py-2 pr-3">Document</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($evidence['entries'] as $entry)
                                <tr class="border-b last:border-0 align-top">
                                    <td class="py-2 pr-3 text-slate-700 whitespace-nowrap">
                                        {{ $entry['date'] ?? '—' }}
                                        @if($entry['period'])<div class="text-xs text-slate-400">{{ $entry['period'] }}</div>@endif
                                    </td>
                                    <td class="py-2 pr-3">
                                        <div class="text-slate-900">{{ $entry['fuel'] }}</div>
                                        <div class="text-xs text-slate-500">{{ $entry['source'] }}@if($entry['supplier']) · {{ $entry['supplier'] }}@endif @if($entry['invoice_number']) · Inv. {{ $entry['invoice_number'] }}@endif</div>
                                    </td>
                                    <td class="py-2 pr-3 text-right whitespace-nowrap">{{ $entry['quantity'] !== null ? number_format($entry['quantity'], 2) . ' ' . $entry['unit'] : '—' }}</td>
                                    <td class="py-2 pr-3 text-right whitespace-nowrap">{{ number_format($entry['tonnes'], 2) }}</td>
                                    <td class="py-2 pr-3 text-xs">
                                        @forelse($entry['documents'] as $doc)
                                            <div class="text-slate-700">{{ $doc['filename'] }}</div>
                                        @empty
                                            <span class="text-red-700">No document</span>
                                        @endforelse
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <p class="mt-6 text-xs text-slate-500">This link works until {{ $link->expires_at->format('d M Y') }}. Each visit and download is recorded for the operator.</p>
        @endunless
    </main>

    <footer class="max-w-4xl mx-auto px-4 sm:px-6 pb-10 text-xs text-slate-400">
        Prepared with MENetZero. The workbook is EAD's own MRV Reporting Template, filled in with the facility's data; it is submitted to EAD through facilitymrv.ead.ae.
    </footer>
</body>
</html>
