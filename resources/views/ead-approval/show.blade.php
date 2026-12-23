<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>Approve EAD MRV report · MENetZero</title>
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
    $companyName = $approval->company->name ?? 'the operator';
    $siteName = $approval->location->name ?? 'the facility';
    $closed = [
        'approved' => ['Approved', 'Approved by ' . $approval->decided_name . ' on ' . $approval->decided_at?->format('d M Y, H:i') . '. Nothing more is needed from you.', 'border-emerald-200 bg-emerald-50 text-emerald-900'],
        'declined' => ['Changes requested', 'Changes were requested by ' . $approval->decided_name . ' on ' . $approval->decided_at?->format('d M Y') . '. Your consultant will send a new link once the report is updated.', 'border-amber-200 bg-amber-50 text-amber-900'],
        'cancelled' => ['Link withdrawn', 'This request was withdrawn, usually because a newer version was sent. Use the most recent link you received.', 'border-slate-200 bg-slate-50 text-slate-800'],
    ][$approval->status] ?? null;
    if (!$closed && $approval->isExpired()) {
        $closed = ['Link expired', 'This link expired on ' . $approval->expires_at->format('d M Y') . '. Ask your consultant to send a new one.', 'border-slate-200 bg-slate-50 text-slate-800'];
    }
@endphp
<body class="bg-slate-50 text-slate-800 font-sans antialiased">
    <header class="bg-white border-b border-slate-200">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 py-4 flex items-center justify-between gap-4">
            <img src="{{ asset('images/menetzero.svg') }}" alt="MENetZero" class="h-7 w-auto">
            <span class="text-sm text-slate-500">Abu Dhabi EAD MRV · operator approval</span>
        </div>
    </header>

    <main class="max-w-3xl mx-auto px-4 sm:px-6 py-8">
        @if (session('status'))
            <div class="mb-6 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
        @endif

        <h1 class="text-xl font-semibold text-slate-900">EAD MRV report for {{ $siteName }}, {{ $approval->year }}</h1>
        <p class="text-sm text-slate-600 mt-1">Prepared for {{ $companyName }}. Requested from {{ $approval->approver_name }}{{ $approval->approver_job_title ? ', ' . $approval->approver_job_title : '' }}.</p>

        <div class="mt-6 grid sm:grid-cols-3 gap-3">
            <div class="rounded-lg bg-white border border-slate-200 px-4 py-3">
                <div class="text-xs text-slate-500">Scope 1 CO₂ + CH₄</div>
                <div class="text-lg font-semibold tabular-nums">{{ number_format($approval->total_tonnes, 2) }} t</div>
            </div>
            <div class="rounded-lg bg-white border border-slate-200 px-4 py-3">
                <div class="text-xs text-slate-500">EAD threshold</div>
                <div class="text-lg font-semibold">{{ $approval->total_tonnes >= \App\Support\Ead\EadReference::THRESHOLD_TONNES ? 'At or above 25,000 t' : 'Below 25,000 t' }}</div>
            </div>
            <div class="rounded-lg bg-white border border-slate-200 px-4 py-3">
                <div class="text-xs text-slate-500">Due to EAD</div>
                <div class="text-lg font-semibold">31 Mar {{ $approval->year + 1 }}</div>
            </div>
        </div>

        @if($approval->status !== 'cancelled')
            <div class="mt-6 rounded-lg bg-white border border-slate-200 px-4 py-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <p class="text-sm text-slate-700">Open the workbook in Excel and check the guidance tab and sheets 2c1 and 2c2: your facility's identifiers, contacts, products and emissions.</p>
                <a href="{{ route('ead-approval.workbook', $token) }}" class="shrink-0 inline-flex items-center rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-700">Download workbook</a>
            </div>
        @endif

        @if($closed)
            <div class="mt-6 rounded-lg border px-4 py-4 {{ $closed[2] }}">
                <p class="font-semibold">{{ $closed[0] }}</p>
                <p class="text-sm mt-1">{{ $closed[1] }}</p>
                @if($approval->decision_note)
                    <p class="text-sm mt-2 whitespace-pre-line">“{{ $approval->decision_note }}”</p>
                @endif
            </div>
        @elseif($canDecide)
            <form method="POST" action="{{ route('ead-approval.decide', $token) }}" class="mt-6 rounded-lg bg-white border border-slate-200 px-4 py-5 space-y-4">
                @csrf
                @if(($errors ?? null)?->any())
                    <div class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800">
                        @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
                    </div>
                @endif

                <fieldset>
                    <legend class="text-sm font-medium text-slate-900 mb-2">Your decision</legend>
                    <label class="flex items-start gap-2 text-sm mb-2">
                        <input type="radio" name="decision" value="approve" class="mt-1" @checked(old('decision', 'approve') === 'approve')>
                        <span>Approve: the report is correct and can be submitted to EAD.</span>
                    </label>
                    <label class="flex items-start gap-2 text-sm">
                        <input type="radio" name="decision" value="decline" class="mt-1" @checked(old('decision') === 'decline')>
                        <span>Ask for changes: something needs correcting first.</span>
                    </label>
                </fieldset>

                <div>
                    <label for="note" class="block text-sm font-medium text-slate-900 mb-1">Comments <span class="font-normal text-slate-500">(required if you ask for changes)</span></label>
                    <textarea id="note" name="note" rows="3" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">{{ old('note') }}</textarea>
                </div>

                <div>
                    <label for="typed_name" class="block text-sm font-medium text-slate-900 mb-1">Type your full name</label>
                    <input id="typed_name" name="typed_name" value="{{ old('typed_name') }}" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" autocomplete="name">
                </div>

                <label class="flex items-start gap-2 text-sm text-slate-700">
                    <input type="checkbox" name="confirm" value="1" class="mt-1" @checked(old('confirm'))>
                    <span>If approving: I confirm I am authorised by {{ $companyName }} to approve this report, and that to the best of my knowledge it is complete and accurate.</span>
                </label>

                <button type="submit" class="inline-flex items-center rounded-lg bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800">Submit decision</button>
                <p class="text-xs text-slate-500">Your name, the time and your IP address are recorded with the decision. This link works until {{ $approval->expires_at->format('d M Y') }}.</p>
            </form>
        @endif
    </main>

    <footer class="max-w-3xl mx-auto px-4 sm:px-6 pb-10 text-xs text-slate-400">
        Prepared with MENetZero. The workbook is EAD's own MRV Reporting Template, filled in with your facility's data; it is submitted to EAD through facilitymrv.ead.ae.
    </footer>
</body>
</html>
