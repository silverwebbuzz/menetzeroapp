@extends('bill-test.layout')

@section('title', $data['supplier_name'] ?? $upload->original_name)

@section('content')
    <a href="{{ route('bill-test.index', $link->token) }}" class="text-sm text-slate-500 hover:text-slate-700">← All bills</a>

    <div class="mt-3 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">{{ $data['supplier_name'] ?? 'Uploaded bill' }}</h1>
            <p class="mt-1 text-sm text-slate-500">
                {{ $upload->original_name }} · uploaded {{ $upload->created_at->format('d M Y, H:i') }}
                @if ($upload->uploaded_by) by {{ $upload->uploaded_by }} @endif
            </p>
        </div>
        @if ($upload->status === 'approved')
            <span class="rounded-full bg-green-100 px-3 py-1 text-sm font-medium text-green-800">Approved{{ $upload->reviewer_name ? ' by '.$upload->reviewer_name : '' }}</span>
        @elseif ($upload->status === 'rejected')
            <span class="rounded-full bg-slate-200 px-3 py-1 text-sm font-medium text-slate-700">Rejected</span>
        @elseif ($upload->status === 'extracted')
            <span class="rounded-full bg-amber-100 px-3 py-1 text-sm font-medium text-amber-800">Please check and approve</span>
        @endif
    </div>

    @include('bills.result', [
        'fileUrl' => route('bill-test.file', [$link->token, $upload->id]),
        'retryUrl' => route('bill-test.retry', [$link->token, $upload->id]),
        'reviewUrl' => route('bill-test.review', [$link->token, $upload->id]),
    ])
@endsection
