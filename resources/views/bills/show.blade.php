@extends('layouts.app')

@section('title', 'Bill - MENetZero')
@section('page-title', 'Upload bill')

@section('content')
@php
    $statusLabels = ['pending' => 'Reading', 'extracted' => 'To check', 'failed' => 'Not read', 'approved' => 'Saved', 'rejected' => 'Rejected'];
@endphp
<div class="w-full">
    <a href="{{ route('bills.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; All bills</a>

    <div class="mt-2 flex flex-wrap items-baseline gap-x-3 gap-y-1">
        <h1 class="text-xl font-semibold text-gray-900">{{ $data['supplier_name'] ?? $upload->original_name }}</h1>
        <span class="text-sm text-gray-500">{{ $upload->original_name }} · uploaded {{ $upload->created_at->format('d M Y, H:i') }}{{ $upload->user ? ' by ' . $upload->user->name : '' }}</span>
        <span class="rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-medium text-gray-700">{{ $statusLabels[$upload->status] ?? $upload->status }}</span>
    </div>

    {{-- The layout shows success and error itself. --}}
    @if (session('info'))
        <div class="mt-4 rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-800" role="alert">{{ session('info') }}</div>
    @endif

    @if ($duplicates->isNotEmpty() && !$upload->isSaved())
        <div class="mt-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            A bill for the same account and period is already saved
            (<a href="{{ route('bills.show', $duplicates->first()->id) }}" class="underline">{{ $duplicates->first()->original_name }}</a>).
            Saving this one too would count that consumption twice.
        </div>
    @endif

    @include('bills.result', [
        'fileUrl' => route('bills.file', $upload->id),
        'retryUrl' => route('bills.retry', $upload->id),
        'reviewUrl' => route('bills.review', $upload->id),
        'saveTo' => [
            'locations' => $locations,
            'location_id' => $defaultLocationId,
            'fiscal_year' => $defaultFiscalYear,
            'savable' => $savable,
        ],
        'readOnly' => $upload->isSaved() || !$canEdit,
        'sidePanel' => 'bills.partials.saved',
    ])
</div>
@endsection
