@extends('layouts.public')

@section('title', 'Your bills — MENetZero Smart inputs')

@push('styles')
    <meta name="robots" content="noindex, nofollow">
    <style>
        .si-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 1rem; box-shadow: 0 1px 3px rgba(15, 23, 42, .06); }
        .si-drop.is-over { border-color: #0d9488; background: #f0fdfa; }
        .si-step[data-state="waiting"] .si-dot { background: #e5e7eb; }
        .si-step[data-state="waiting"] { color: #9ca3af; }
        .si-step[data-state="active"] .si-dot { background: #ccfbf1; box-shadow: 0 0 0 4px rgba(13, 148, 136, .15); animation: si-pulse 1.2s ease-in-out infinite; }
        .si-step[data-state="active"] { color: #0f172a; font-weight: 600; }
        .si-step[data-state="done"] .si-dot { background: #0d9488; }
        .si-step[data-state="done"] .si-dot::after { content: '✓'; color: #fff; font-size: 11px; font-weight: 700; }
        .si-step[data-state="done"] { color: #334155; }
        @keyframes si-pulse { 50% { box-shadow: 0 0 0 7px rgba(13, 148, 136, .08); } }
        .si-bar { transition: width .8s ease; }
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
                <form id="upload-form" method="POST" action="{{ route('smart-inputs.upload') }}" enctype="multipart/form-data">
                    @csrf
                    <div id="upload-pick">
                        <h2 class="text-lg font-bold text-gray-900">Upload a bill</h2>
                        <p class="mt-1 text-sm text-gray-500">Electricity, water, district cooling, gas or fuel, from any UAE supplier.</p>

                        @if ($left === 0)
                            <div class="mt-5 rounded-xl bg-gray-50 p-5 text-sm text-gray-600">
                                <p class="font-semibold text-gray-900">You’ve used your {{ $perLead }} free bills</p>
                                <p class="mt-1">Open the results on the right, or talk to us about reading all your company’s bills.</p>
                            </div>
                        @else
                            <label id="drop" class="si-drop mt-5 flex cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed border-gray-300 px-4 py-10 text-center transition">
                                <svg class="h-10 w-10 text-teal-600" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 0l-4 4m4-4l4 4M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2"/></svg>
                                <span id="drop-label" class="mt-3 text-sm font-semibold text-gray-900">Drop your bill here, or <span class="text-teal-700 underline">browse</span></span>
                                <span class="mt-1 text-xs text-gray-500">PDF up to 10 MB · photo (JPG, PNG, WebP) up to 5 MB</span>
                                <input id="bill-input" type="file" name="bill" required accept="application/pdf,image/jpeg,image/png,image/webp" class="sr-only">
                            </label>

                            @if ($errors->any())
                                <div class="mkt-alert-error mt-4">{{ $errors->first() }}</div>
                            @endif

                            <button id="upload-button" type="submit" disabled
                                    class="mt-5 w-full rounded-full bg-teal-600 px-6 py-3 text-sm font-semibold text-white transition hover:bg-teal-700 disabled:cursor-not-allowed disabled:opacity-40">
                                Read this bill
                            </button>
                            <p class="mt-3 text-center text-xs text-gray-400">DEWA · ADDC · AADC · SEWA · Etihad WE · Empower · Tabreed · ADNOC · ENOC</p>
                        @endif
                    </div>

                    {{-- Shown once the form is sent. The steps advance on a timer while the
                         server reads the bill; the page moves on to the result as soon as it is ready. --}}
                    <div id="upload-progress" class="hidden" aria-live="polite">
                        <div class="flex items-center gap-3">
                            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-teal-50 text-teal-700">
                                <svg class="h-5 w-5 animate-spin" fill="none" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" class="opacity-20"/><path d="M22 12a10 10 0 00-10-10" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
                            </div>
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-gray-900">Reading your bill</p>
                                <p id="progress-file" class="truncate text-xs text-gray-500"></p>
                            </div>
                            <span id="progress-time" class="ml-auto text-xs tabular-nums text-gray-400">0s</span>
                        </div>

                        <div class="mt-5 h-2 overflow-hidden rounded-full bg-gray-100">
                            <div id="progress-bar" class="si-bar h-full rounded-full bg-teal-600" style="width:4%"></div>
                        </div>

                        <ol class="mt-6 space-y-4 text-sm">
                            @foreach ([
                                'Uploading securely',
                                'Reading every page of the bill',
                                'Finding meters, readings and charges',
                                'Assigning each line to its scope',
                                'Calculating CO₂e with UAE emission factors',
                            ] as $step)
                                <li class="si-step flex items-center gap-3" data-state="waiting">
                                    <span class="si-dot flex h-5 w-5 shrink-0 items-center justify-center rounded-full"></span>
                                    {{ $step }}
                                </li>
                            @endforeach
                        </ol>

                        <div class="mt-6 rounded-xl bg-teal-50 px-4 py-3 text-xs text-teal-900">
                            <span class="font-semibold">Did you know?</span> <span id="progress-tip"></span>
                        </div>
                        <p class="mt-4 text-center text-xs text-gray-400">Usually 20 to 60 seconds. Please keep this page open.</p>
                    </div>
                </form>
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

@push('scripts')
<script>
(function () {
    var form = document.getElementById('upload-form');
    var input = document.getElementById('bill-input');
    if (!form || !input) return;

    var drop = document.getElementById('drop');
    var label = document.getElementById('drop-label');
    var button = document.getElementById('upload-button');

    function picked() {
        var file = input.files[0];
        button.disabled = !file;
        if (file) label.innerHTML = '<span class="text-teal-700">' + file.name.replace(/[<>&"]/g, '') + '</span> · ' + (file.size / 1048576).toFixed(1) + ' MB';
    }
    input.addEventListener('change', picked);
    ['dragenter', 'dragover'].forEach(function (e) { drop.addEventListener(e, function (ev) { ev.preventDefault(); drop.classList.add('is-over'); }); });
    ['dragleave', 'drop'].forEach(function (e) { drop.addEventListener(e, function (ev) { ev.preventDefault(); drop.classList.remove('is-over'); }); });
    drop.addEventListener('drop', function (ev) {
        if (ev.dataTransfer.files.length) { input.files = ev.dataTransfer.files; picked(); }
    });

    var tips = [
        'DEWA prints water in imperial gallons. We convert it to m³ for your GRI water figures.',
        'Electricity is Scope 2. Each emirate has its own grid factor, so the emirate on the bill matters.',
        '“Total due” can include last month’s balance. We read this period’s own charges.',
        'District cooling is billed in ton-hours of refrigeration, and it counts as Scope 2.',
        'Diesel for generators and vehicles is Scope 1: fuel burned by you.',
    ];

    form.addEventListener('submit', function () {
        button.disabled = true;
        document.getElementById('upload-pick').classList.add('hidden');
        document.getElementById('upload-progress').classList.remove('hidden');
        document.getElementById('progress-file').textContent = input.files[0] ? input.files[0].name : '';

        var steps = document.querySelectorAll('.si-step');
        // When each step starts, in seconds. Reading the bill is the long part.
        var starts = [0, 3, 14, 26, 36];
        var bar = document.getElementById('progress-bar');
        var clock = document.getElementById('progress-time');
        var tip = document.getElementById('progress-tip');
        var began = Date.now();
        tip.textContent = tips[0];

        function tick() {
            var s = (Date.now() - began) / 1000;
            clock.textContent = Math.floor(s) + 's';
            steps.forEach(function (el, i) {
                var next = starts[i + 1];
                el.dataset.state = s < starts[i] ? 'waiting' : (next === undefined || s < next ? 'active' : 'done');
            });
            // Eases towards 95% and never claims to be finished; the result page is the finish.
            bar.style.width = Math.min(95, 4 + 91 * (1 - Math.exp(-s / 22))).toFixed(1) + '%';
            tip.textContent = tips[Math.floor(s / 9) % tips.length];
        }
        tick();
        setInterval(tick, 500);
    });
})();
</script>
@endpush
