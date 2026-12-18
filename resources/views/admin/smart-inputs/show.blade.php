@extends('admin.layouts.app')

@section('title', $lead->company_name . ' | Smart inputs leads')
@section('page-title', 'Smart inputs lead')

@php
    $statusStyles = [
        'pending' => 'bg-gray-100 text-gray-600', 'extracted' => 'bg-amber-100 text-amber-800', 'failed' => 'bg-red-100 text-red-700',
        'approved' => 'bg-green-100 text-green-800', 'rejected' => 'bg-gray-200 text-gray-600',
    ];
    $statusLabels = ['pending' => 'Reading', 'extracted' => 'Not reviewed', 'failed' => 'Not read', 'approved' => 'Approved', 'rejected' => 'Rejected'];
@endphp

@section('content')
    <a href="{{ route('admin.smart-inputs.index') }}" class="text-sm text-gray-500 hover:text-gray-700">← All leads</a>

    <div class="mt-3 grid lg:grid-cols-3 gap-6">
        <div class="bg-white shadow rounded-lg p-5">
            <h2 class="text-lg font-semibold text-gray-900">{{ $lead->name }}</h2>
            <p class="text-sm text-gray-500">{{ $lead->company_name }}</p>

            <div class="mt-4 flex flex-wrap gap-2">
                <a href="mailto:{{ $lead->email }}?subject={{ rawurlencode('Your Smart inputs results') }}" class="bg-purple-600 hover:bg-purple-700 text-white px-3 py-1.5 rounded-lg text-sm font-medium">Email</a>
                @if ($url = $lead->whatsappUrl())
                    <a href="{{ $url }}" target="_blank" rel="noopener" class="bg-green-600 hover:bg-green-700 text-white px-3 py-1.5 rounded-lg text-sm font-medium">WhatsApp</a>
                @endif
            </div>

            <dl class="mt-5 space-y-2 text-sm">
                @foreach ([
                    'Email' => $lead->email . ($lead->isVerified() ? '' : ' (not verified)'),
                    'WhatsApp' => $lead->phone ?: '–',
                    'Bills left' => $lead->billsLeft() . ' of ' . config('bills.smart_inputs.bills_per_lead'),
                    'Signed up' => $lead->created_at->format('d M Y, H:i'),
                    'Verified' => $lead->email_verified_at?->format('d M Y, H:i') ?? '–',
                    'Last seen' => $lead->last_seen_at?->format('d M Y, H:i') ?? '–',
                    'Consent given' => $lead->consent_at?->format('d M Y, H:i') ?? '–',
                    'Source / medium' => collect([$lead->utm_source, $lead->utm_medium])->filter()->implode(' / ') ?: '–',
                    'Campaign' => $lead->utm_campaign ?: '–',
                    'Referrer' => $lead->referrer ?: 'direct',
                    'IP' => $lead->ip ?: '–',
                ] as $label => $value)
                    <div class="flex gap-3">
                        <dt class="w-32 shrink-0 text-gray-500">{{ $label }}</dt>
                        <dd class="min-w-0 break-words text-gray-900">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
        </div>

        <div class="lg:col-span-2 bg-white shadow rounded-lg">
            <div class="px-4 py-3 border-b border-gray-200">
                <h2 class="text-lg font-medium text-gray-900">Bills</h2>
            </div>
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-2 text-left font-medium text-gray-500">Bill</th>
                        <th class="px-4 py-2 text-left font-medium text-gray-500">Period</th>
                        <th class="px-4 py-2 text-left font-medium text-gray-500">kg CO₂e</th>
                        <th class="px-4 py-2 text-left font-medium text-gray-500">Status</th>
                        <th class="px-4 py-2 text-left font-medium text-gray-500">Cost</th>
                        <th class="px-4 py-2 text-left font-medium text-gray-500">Uploaded</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse ($uploads as $upload)
                        @php $data = $upload->data() ?? []; @endphp
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-2">
                                <a href="{{ route('admin.smart-inputs.bill', $upload) }}" class="font-medium text-purple-700 hover:underline">{{ $data['supplier_name'] ?? $upload->original_name }}</a>
                                <div class="text-xs text-gray-500">{{ $upload->original_name }}</div>
                            </td>
                            <td class="px-4 py-2 text-xs text-gray-600">{{ trim(($data['period_start'] ?? '') . ' – ' . ($data['period_end'] ?? ''), ' –') ?: '–' }}</td>
                            <td class="px-4 py-2">{{ isset($upload->calculation['totals']['total_kg']) ? number_format($upload->calculation['totals']['total_kg'], 1) : '–' }}</td>
                            <td class="px-4 py-2">
                                <span class="rounded-full px-2 py-0.5 text-xs {{ $statusStyles[$upload->status] ?? '' }}">{{ $statusLabels[$upload->status] ?? $upload->status }}</span>
                                @if ($upload->reviewed_data)
                                    <span class="rounded-full bg-blue-100 px-2 py-0.5 text-xs text-blue-800">corrected</span>
                                @endif
                                @if ($upload->removed_by_uploader_at)
                                    <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-600">removed by visitor</span>
                                @endif
                            </td>
                            <td class="px-4 py-2 text-xs">{{ $upload->cost_usd !== null ? '$' . number_format((float) $upload->cost_usd, 4) : '–' }}</td>
                            <td class="px-4 py-2 text-xs text-gray-600 whitespace-nowrap">{{ $upload->created_at->format('d M Y, H:i') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-6 text-center text-gray-500">No bills uploaded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
