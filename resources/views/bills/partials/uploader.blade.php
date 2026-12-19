{{--
    Drop zone and the progress panel shown while a bill is read. Shared by
    the public demo (/smart-inputs/try) and the in-app page (/bills).

    Expects $action (the upload URL). When $blockedTitle is set the drop zone
    is replaced by that message, $blockedBody and the optional $blockedActions
    (trusted HTML: links built with route()).

    Styles and script are inline so the partial works under both the public
    and the app layout.
--}}
<style>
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

{{-- The message stays outside the upload form: $blockedActions may hold a form of its own. --}}
@if ($blockedTitle ?? null)
    <h2 class="text-lg font-bold text-gray-900">Upload a bill</h2>
    <p class="mt-1 text-sm text-gray-500">Electricity, water, district cooling, gas or fuel, from any UAE supplier.</p>
    <div class="mt-5 rounded-xl bg-gray-50 p-5 text-sm text-gray-600">
        <p class="font-semibold text-gray-900">{{ $blockedTitle }}</p>
        @if ($blockedBody ?? null)
            <p class="mt-1">{{ $blockedBody }}</p>
        @endif
        {!! $blockedActions ?? '' !!}
    </div>
    @if ($errors->has('bill'))
        <div class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ $errors->first('bill') }}</div>
    @endif
@else
<form id="upload-form" method="POST" action="{{ $action }}" enctype="multipart/form-data">
    @csrf
    <div id="upload-pick">
        <h2 class="text-lg font-bold text-gray-900">Upload a bill</h2>
        <p class="mt-1 text-sm text-gray-500">Electricity, water, district cooling, gas or fuel, from any UAE supplier.</p>

        <label id="drop" class="si-drop mt-5 flex cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed border-gray-300 px-4 py-10 text-center transition">
            <svg class="h-10 w-10 text-teal-600" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 0l-4 4m4-4l4 4M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2"/></svg>
            <span id="drop-label" class="mt-3 text-sm font-semibold text-gray-900">Drop your bill here, or <span class="text-teal-700 underline">browse</span></span>
            <span class="mt-1 text-xs text-gray-500">PDF up to 10 MB · photo (JPG, PNG, WebP) up to 5 MB</span>
            <input id="bill-input" type="file" name="bill" required accept="application/pdf,image/jpeg,image/png,image/webp" class="sr-only">
        </label>

        @if ($errors->any())
            <div class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ $errors->first() }}</div>
        @endif

        <button id="upload-button" type="submit" disabled
                class="mt-5 w-full rounded-full bg-teal-600 px-6 py-3 text-sm font-semibold text-white transition hover:bg-teal-700 disabled:cursor-not-allowed disabled:opacity-40">
            Read this bill
        </button>
        <p class="mt-3 text-center text-xs text-gray-400">DEWA · ADDC · AADC · SEWA · Etihad WE · Empower · Tabreed · ADNOC · ENOC</p>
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
@endif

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
