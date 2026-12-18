@extends('layouts.public')

@section('title', 'Your bills — MENetZero Smart inputs')

@push('styles')
    <meta name="robots" content="noindex, nofollow">
@endpush

@php
    $perLead = (int) config('bills.smart_inputs.bills_per_lead');
    $contact = config('bills.smart_inputs.contact_email');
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
<div class="mkt-container py-10">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Hello {{ $lead->name }}</h1>
            <p class="text-sm text-gray-500">{{ $lead->company_name }} · {{ $lead->email }}</p>
        </div>
        <form method="POST" action="{{ route('smart-inputs.sign-out') }}">
            @csrf
            <button class="text-sm text-gray-500 hover:underline">Not you? Sign out</button>
        </form>
    </div>

    @if (session('status'))
        <div class="mkt-alert-success mt-6">{{ session('status') }}</div>
    @endif

    <div class="mt-8 grid lg:grid-cols-5 gap-8">
        <section class="lg:col-span-2">
            <form id="upload-form" method="POST" action="{{ route('smart-inputs.upload') }}" enctype="multipart/form-data" class="mkt-feature-card space-y-4">
                @csrf
                <div class="flex items-center justify-between">
                    <h2 class="text-lg font-bold text-gray-900">Upload a bill</h2>
                    <span class="mkt-pill">{{ $left }} of {{ $perLead }} left</span>
                </div>
                <p class="text-sm text-gray-600">
                    Any UAE electricity, water, district cooling, gas or fuel bill: DEWA, ADDC, AADC, SEWA, Etihad WE,
                    Empower, Tabreed, ADNOC, ENOC and others.
                </p>

                <input type="file" name="bill" required accept="application/pdf,image/jpeg,image/png,image/webp" @disabled($left === 0)
                       class="block w-full text-sm text-gray-600 file:mr-3 file:rounded-md file:border-0 file:bg-teal-600 file:px-4 file:py-2 file:text-sm file:font-medium file:text-white hover:file:bg-teal-700">
                <p class="text-xs text-gray-500">PDF up to 10 MB, or a photo (JPG, PNG, WebP) up to 5 MB.</p>

                @if ($errors->any())
                    <div class="mkt-alert-error">{{ $errors->first() }}</div>
                @endif

                <button id="upload-button" type="submit" class="mkt-btn mkt-btn-primary mkt-btn-block" @disabled($left === 0)>Read this bill</button>
                <p id="upload-wait" class="hidden text-center text-sm text-gray-500">Reading your bill. This usually takes 20 to 60 seconds…</p>
            </form>

            <div class="mkt-info-card mt-6 text-sm text-gray-600">
                @if ($left === 0)
                    <p class="font-semibold text-gray-900 mb-1">You’ve used your {{ $perLead }} free bills</p>
                @else
                    <p class="font-semibold text-gray-900 mb-1">Want this for all your bills?</p>
                @endif
                <p>In a MENetZero account every approved bill goes straight into your carbon inventory. Talk to us at
                    <a href="mailto:{{ $contact }}" class="mkt-text-brand underline">{{ $contact }}</a>.</p>
            </div>
        </section>

        <section class="lg:col-span-3">
            <h2 class="text-lg font-bold text-gray-900">Your bills</h2>
            @if ($uploads->isEmpty())
                <p class="mt-4 text-sm text-gray-500">Nothing uploaded yet. Your results will appear here.</p>
            @else
                <div class="mt-4 bg-white rounded-xl border border-gray-200 divide-y divide-gray-100">
                    @foreach ($uploads as $upload)
                        @php
                            $data = $upload->data();
                            $total = $upload->calculation['totals']['total_kg'] ?? null;
                        @endphp
                        <a href="{{ route('smart-inputs.show', $upload->id) }}" class="flex items-center gap-4 px-4 py-3 hover:bg-gray-50">
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-medium text-gray-800 truncate">{{ $data['supplier_name'] ?? $upload->original_name }}</p>
                                <p class="text-xs text-gray-500 truncate">
                                    {{ $upload->created_at->format('d M Y, H:i') }}
                                    @if (!empty($data['period_start']) && !empty($data['period_end']))
                                        · {{ \Carbon\Carbon::parse($data['period_start'])->format('d M') }} – {{ \Carbon\Carbon::parse($data['period_end'])->format('d M Y') }}
                                    @endif
                                </p>
                            </div>
                            @if ($total !== null && $total > 0)
                                <span class="text-sm font-medium text-gray-700 whitespace-nowrap">{{ number_format($total, 1) }} kg CO₂e</span>
                            @endif
                            <span class="text-xs font-medium rounded-full px-2.5 py-1 {{ $statusStyles[$upload->status] ?? '' }}">{{ $statusLabels[$upload->status] ?? $upload->status }}</span>
                        </a>
                    @endforeach
                </div>
            @endif
        </section>
    </div>
</div>
@endsection

@push('scripts')
<script>
    document.getElementById('upload-form').addEventListener('submit', function () {
        var button = document.getElementById('upload-button');
        button.disabled = true;
        button.textContent = 'Reading…';
        document.getElementById('upload-wait').classList.remove('hidden');
    });
</script>
@endpush
