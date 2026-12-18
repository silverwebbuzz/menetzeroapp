@extends('layouts.public')

@section('title', ($data['supplier_name'] ?? 'Your bill') . ' — MENetZero Smart inputs')

@push('styles')
    <meta name="robots" content="noindex, nofollow">
@endpush

@php
    $contact = config('bills.smart_inputs.contact_email');
    $categoryDefs = \App\Services\Bills\BillEmissionCalculator::CATEGORIES;
    $period = collect([$data['period_start'] ?? null, $data['period_end'] ?? null])
        ->filter()->map(fn ($d) => \Carbon\Carbon::parse($d)->format('d M Y'))->implode(' – ');
    // Only lines with a calculated figure would become entries in an account.
    $entries = collect($calc['lines'] ?? [])->filter(fn ($l) => $l['co2e_kg'] !== null || $l['water_m3'] !== null);
@endphp

@section('content')
<div class="mkt-container py-10">
    <a href="{{ route('smart-inputs.workspace') }}" class="text-sm text-gray-500 hover:text-gray-700">← Your bills</a>

    <div class="mt-3 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">{{ $data['supplier_name'] ?? 'Your bill' }}</h1>
            <p class="mt-1 text-sm text-gray-500">{{ $upload->original_name }} · uploaded {{ $upload->created_at->format('d M Y, H:i') }}</p>
        </div>
        @if ($upload->status === 'approved')
            <span class="rounded-full bg-green-100 px-3 py-1 text-sm font-medium text-green-800">Approved</span>
        @elseif ($upload->status === 'extracted')
            <span class="rounded-full bg-amber-100 px-3 py-1 text-sm font-medium text-amber-800">Please check and approve</span>
        @endif
    </div>

    @if (session('status'))
        <div class="mkt-alert-success mt-6">{{ session('status') }}</div>
    @endif

    {{-- What approving would do in a real account. The demo saves nothing to an inventory. --}}
    @if ($upload->status === 'approved')
        <div class="mt-6 rounded-xl border border-green-200 bg-green-50 p-5">
            <h2 class="text-base font-semibold text-green-900">In your MENetZero account, this bill would now be saved as:</h2>
            @if ($entries->isEmpty())
                <p class="mt-2 text-sm text-green-900">No line on this bill had a figure that could be calculated, so nothing would be added.</p>
            @else
                <ul class="mt-3 space-y-2 text-sm text-green-900">
                    @foreach ($entries as $entry)
                        <li class="flex flex-wrap gap-x-2">
                            <strong>{{ $entry['scope'] ?? 'Water' }}</strong>
                            <span>→ {{ $categoryDefs[$entry['category']]['label'] ?? $entry['category'] }}</span>
                            @if (!empty($entry['factor']['region']))<span>· {{ $entry['factor']['region'] }}</span>@endif
                            @if ($period)<span>· {{ $period }}</span>@endif
                            <span>· {{ number_format((float) $entry['quantity'], 2) }} {{ $entry['unit'] }}</span>
                            @if ($entry['co2e_kg'] !== null)
                                <span>= <strong>{{ number_format((float) $entry['co2e_kg'], 1) }} kg CO₂e</strong></span>
                            @elseif ($entry['water_m3'] !== null)
                                <span>= <strong>{{ number_format((float) $entry['water_m3'], 2) }} m³</strong> water withdrawal</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
            <p class="mt-4 text-sm text-green-900">…with this bill attached as evidence. No typing, no spreadsheet.</p>
            <a href="mailto:{{ $contact }}?subject={{ rawurlencode('Smart inputs for ' . $lead->company_name) }}" class="mkt-btn mkt-btn-primary mt-4">Set this up for my company</a>
        </div>
    @endif

    @include('bills.result', [
        'demo' => true,
        'fileUrl' => route('smart-inputs.file', $upload->id),
        'retryUrl' => route('smart-inputs.retry', $upload->id),
        'reviewUrl' => route('smart-inputs.review', $upload->id),
    ])

    <div class="mt-8 text-right text-sm">
        <form method="POST" action="{{ route('smart-inputs.remove', $upload->id) }}" class="inline"
              onsubmit="return confirm('Remove this bill from your list?\n\nIt still counts towards your free bills, and MENetZero keeps a copy to improve bill reading, as you agreed when signing up.');">
            @csrf
            <button class="text-gray-400 hover:text-red-700 hover:underline">Remove from my list</button>
        </form>
    </div>
</div>

@include('smart-inputs.partials.cta', [
    'eyebrow' => 'Questions about this result?',
    'headline' => 'Let’s go through it',
    'highlight' => 'with your own numbers',
    'text' => 'Tell us what you’d like to check, or how many sites and bills you handle each month. We’ll show you how it fits your carbon reporting.',
    'subject' => 'Smart inputs result: ' . ($data['supplier_name'] ?? $upload->original_name),
])
@endsection
