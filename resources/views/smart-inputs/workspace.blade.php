@extends('layouts.public')

@section('title', 'Your bills — MENetZero Smart inputs')

@push('styles')
    <meta name="robots" content="noindex, nofollow">
    <style>
        .si-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 1rem; box-shadow: 0 1px 3px rgba(15, 23, 42, .06); }
    </style>
@endpush

@php
    $perLead = (int) config('bills.smart_inputs.bills_per_lead');
    $used = $perLead - $left;
    $statusStyles = [
        'pending' => 'bg-slate-100 text-slate-600',
        'extracted' => 'bg-amber-100 text-amber-800',
        'failed' => 'bg-red-100 text-red-700',
        'approved' => 'bg-green-100 text-green-800',
        'rejected' => 'bg-slate-200 text-slate-600',
    ];
    $statusLabels = ['pending' => 'Reading', 'extracted' => 'To check', 'failed' => 'Not read', 'approved' => 'Approved', 'rejected' => 'Rejected'];
@endphp

@section('content')
<div style="background:linear-gradient(180deg,#f0fdfa 0%,#ffffff 100%);">
    <div class="mkt-container pt-10 pb-12">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.2em] text-teal-700">Smart inputs · demo</p>
                <h1 class="mt-2 text-3xl font-bold text-gray-900">Hello {{ $lead->name }}</h1>
                <p class="mt-1 text-sm text-gray-500">{{ $lead->company_name }} · {{ $lead->email }}</p>
            </div>
            <div class="flex items-center gap-4">
                <div class="flex items-center gap-2" title="{{ $left }} of {{ $perLead }} free bills left">
                    @for ($i = 0; $i < $perLead; $i++)
                        <span class="flex h-9 w-9 items-center justify-center rounded-lg border text-xs font-semibold
                            {{ $i < $used ? 'border-teal-600 bg-teal-600 text-white' : 'border-dashed border-teal-300 bg-white text-teal-600' }}">
                            {{ $i < $used ? '✓' : $i + 1 }}
                        </span>
                    @endfor
                    <span class="ml-1 text-sm text-gray-600">{{ $left }} of {{ $perLead }} left</span>
                </div>
                <form method="POST" action="{{ route('smart-inputs.sign-out') }}">
                    @csrf
                    <button class="text-sm text-gray-500 hover:underline">Sign out</button>
                </form>
            </div>
        </div>

        @if (session('status'))
            <div class="mkt-alert-success mt-6">{{ session('status') }}</div>
        @endif

        <div class="mt-8 grid lg:grid-cols-5 gap-8 items-start">
            {{-- Upload, then progress while the bill is read --}}
            <section class="lg:col-span-2 si-card p-6">
                @include('bills.partials.uploader', [
                    'action' => route('smart-inputs.upload'),
                    'blockedTitle' => $left === 0 ? "You’ve used your {$perLead} free bills" : null,
                    'blockedBody' => 'Open the results on the right, or talk to us about reading all your company’s bills.',
                ])
            </section>

            {{-- Results --}}
            <section class="lg:col-span-3">
                <h2 class="text-lg font-bold text-gray-900">Your bills</h2>
                @if ($uploads->isEmpty())
                    <div class="si-card mt-4 p-8">
                        <p class="text-sm font-semibold text-gray-900">Your results will appear here</p>
                        <p class="mt-1 text-sm text-gray-500">For each bill you’ll see:</p>
                        <ul class="mt-5 grid sm:grid-cols-2 gap-4 text-sm text-gray-600">
                            @foreach ([
                                ['Every value read', 'Account, period, meter readings, kWh, m³, litres, VAT and total.'],
                                ['The right scope', 'Electricity and cooling to Scope 2, fuel and gas to Scope 1.'],
                                ['kg CO₂e per line', 'Calculated with the factor for your emirate and year.'],
                                ['A form ready to approve', 'Fix anything that looks wrong, then approve.'],
                            ] as $item)
                                <li class="flex gap-3">
                                    <span class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-teal-100 text-[11px] font-bold text-teal-700">✓</span>
                                    <span><span class="font-medium text-gray-900">{{ $item[0] }}.</span> {{ $item[1] }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @else
                    <div class="si-card mt-4 divide-y divide-gray-100 overflow-hidden">
                        @foreach ($uploads as $upload)
                            @php
                                $data = $upload->data();
                                $total = $upload->calculation['totals']['total_kg'] ?? null;
                            @endphp
                            <a href="{{ route('smart-inputs.show', $upload->id) }}" class="flex items-center gap-4 px-5 py-4 hover:bg-gray-50">
                                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-teal-50 text-teal-700">
                                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6M7 3h7l5 5v11a2 2 0 01-2 2H7a2 2 0 01-2-2V5a2 2 0 012-2z"/></svg>
                                </div>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-semibold text-gray-900">{{ $data['supplier_name'] ?? $upload->original_name }}</p>
                                    <p class="truncate text-xs text-gray-500">
                                        @if (!empty($data['period_start']) && !empty($data['period_end']))
                                            {{ \Carbon\Carbon::parse($data['period_start'])->format('d M') }} – {{ \Carbon\Carbon::parse($data['period_end'])->format('d M Y') }} ·
                                        @endif
                                        uploaded {{ $upload->created_at->format('d M, H:i') }}
                                    </p>
                                </div>
                                @if ($total !== null && $total > 0)
                                    <span class="whitespace-nowrap text-sm font-semibold text-gray-900">{{ number_format($total, 1) }} <span class="font-normal text-gray-500">kg CO₂e</span></span>
                                @endif
                                <span class="rounded-full px-2.5 py-1 text-xs font-medium {{ $statusStyles[$upload->status] ?? '' }}">{{ $statusLabels[$upload->status] ?? $upload->status }}</span>
                            </a>
                        @endforeach
                    </div>
                @endif
            </section>
        </div>
    </div>
</div>

@include('smart-inputs.partials.cta', [
    'eyebrow' => 'Beyond the demo',
    'headline' => 'Every bill, every site,',
    'highlight' => 'straight into your inventory',
    'subject' => 'Smart inputs for ' . $lead->company_name,
])
@endsection
