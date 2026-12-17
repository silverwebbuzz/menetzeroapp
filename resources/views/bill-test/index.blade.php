@extends('bill-test.layout')

@section('title', 'Upload a bill')

@php
    $statusStyles = [
        'pending' => 'bg-slate-100 text-slate-600',
        'extracted' => 'bg-amber-100 text-amber-800',
        'failed' => 'bg-red-100 text-red-700',
        'approved' => 'bg-green-100 text-green-800',
        'rejected' => 'bg-slate-200 text-slate-600',
    ];
    $statusLabels = [
        'pending' => 'Reading', 'extracted' => 'To check', 'failed' => 'Failed',
        'approved' => 'Approved', 'rejected' => 'Rejected',
    ];
@endphp

@section('content')
    <div class="grid lg:grid-cols-5 gap-8">
        <section class="lg:col-span-2">
            <h1 class="text-2xl font-semibold text-slate-900">Upload a bill</h1>
            <p class="mt-2 text-sm text-slate-600">
                Electricity, water, district cooling, gas or fuel. MENetZero reads every value, works out the emission scope
                and calculates the CO₂e with UAE and DESNZ emission factors. You then check and approve it.
            </p>

            <form id="upload-form" method="POST" action="{{ route('bill-test.store', $link->token) }}" enctype="multipart/form-data"
                  class="mt-6 bg-white rounded-xl border border-slate-200 p-5 space-y-4">
                @csrf
                <label class="block">
                    <span class="text-sm font-medium text-slate-700">Bill file</span>
                    <input type="file" name="bill" required accept="application/pdf,image/jpeg,image/png,image/webp"
                           class="mt-2 block w-full text-sm text-slate-600 file:mr-3 file:rounded-md file:border-0 file:bg-green-600 file:px-4 file:py-2 file:text-sm file:font-medium file:text-white hover:file:bg-green-700">
                    <span class="mt-1 block text-xs text-slate-500">PDF up to 10 MB, or a photo (JPG, PNG, WebP) up to 5 MB.</span>
                </label>
                <label class="block">
                    <span class="text-sm font-medium text-slate-700">Your name <span class="font-normal text-slate-400">(optional)</span></span>
                    <input type="text" name="uploaded_by" value="{{ old('uploaded_by') }}" maxlength="191"
                           class="mt-2 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-green-600 focus:outline-none">
                </label>

                @if ($errors->any())
                    <div class="rounded-md bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>
                @endif

                <button id="upload-button" type="submit" @disabled($remaining === 0)
                        class="w-full rounded-md bg-green-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-green-700 disabled:opacity-50">
                    Read this bill
                </button>
                <p id="upload-wait" class="hidden text-center text-sm text-slate-500">Reading your bill. This usually takes 10 to 40 seconds…</p>
                <p class="text-xs text-slate-400 text-center">{{ $remaining }} {{ \Illuminate\Support\Str::plural('upload', $remaining) }} left today</p>
            </form>
        </section>

        <section class="lg:col-span-3">
            <h2 class="text-lg font-semibold text-slate-900">Uploaded bills</h2>
            @if ($uploads->isEmpty())
                <p class="mt-4 text-sm text-slate-500">Nothing uploaded yet.</p>
            @else
                <div class="mt-4 bg-white rounded-xl border border-slate-200 divide-y divide-slate-100">
                    @foreach ($uploads as $upload)
                        @php
                            $data = $upload->data();
                            $total = $upload->calculation['totals']['total_kg'] ?? null;
                        @endphp
                        <a href="{{ route('bill-test.show', [$link->token, $upload->id]) }}" class="flex items-center gap-4 px-4 py-3 hover:bg-slate-50">
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-medium text-slate-800 truncate">{{ $data['supplier_name'] ?? $upload->original_name }}</p>
                                <p class="text-xs text-slate-500 truncate">
                                    {{ $upload->created_at->format('d M Y, H:i') }}
                                    @if (!empty($data['period_start']) && !empty($data['period_end']))
                                        · {{ \Carbon\Carbon::parse($data['period_start'])->format('d M') }} – {{ \Carbon\Carbon::parse($data['period_end'])->format('d M Y') }}
                                    @endif
                                </p>
                            </div>
                            @if ($total !== null && $total > 0)
                                <span class="text-sm font-medium text-slate-700 whitespace-nowrap">{{ number_format($total, 1) }} kg CO₂e</span>
                            @endif
                            <span class="text-xs font-medium rounded-full px-2.5 py-1 {{ $statusStyles[$upload->status] ?? '' }}">{{ $statusLabels[$upload->status] ?? $upload->status }}</span>
                        </a>
                    @endforeach
                </div>
            @endif
        </section>
    </div>
@endsection

@push('scripts')
<script>
    document.getElementById('upload-form').addEventListener('submit', function () {
        const button = document.getElementById('upload-button');
        button.disabled = true;
        button.textContent = 'Reading…';
        document.getElementById('upload-wait').classList.remove('hidden');
    });
</script>
@endpush
