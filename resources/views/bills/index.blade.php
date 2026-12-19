@extends('layouts.app')

@section('title', 'Upload bill - MENetZero')
@section('page-title', 'Upload bill')

@php
    $statusStyles = [
        'pending' => 'bg-slate-100 text-slate-600',
        'extracted' => 'bg-amber-100 text-amber-800',
        'failed' => 'bg-red-100 text-red-700',
        'approved' => 'bg-green-100 text-green-800',
        'rejected' => 'bg-slate-200 text-slate-600',
    ];
    $statusLabels = ['pending' => 'Reading', 'extracted' => 'To check', 'failed' => 'Not read', 'approved' => 'Saved', 'rejected' => 'Rejected'];

    $total = $allowance['unlimited'] ? null : $allowance['included'] + $allowance['top_up'];
    $pct = $total ? min(100, round($allowance['used'] / max(1, $total) * 100)) : null;
    $exhausted = !$allowance['unlimited'] && $allowance['remaining'] === 0;
    $topUpLabel = number_format($topUp['bills']) . ' more bills · AED ' . number_format($topUp['price_aed']);

    // Buttons under the "used up" message, and under the counter.
    $offerTopUp = $allowance['can_buy_top_up'] && $canBuy;
    $offerUpgrade = !$allowance['managed'] && $canBuy;
    $topUpForm = $offerTopUp
        ? '<form method="POST" action="' . e(route('bills.top-up')) . '" class="mt-4">' . csrf_field()
          . '<button class="w-full rounded-full bg-teal-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-teal-700">Buy ' . e($topUpLabel) . '</button></form>'
        : '';
    $upgradeLink = $offerUpgrade
        ? '<a href="' . e(route('subscriptions.upgrade')) . '" class="mt-3 block text-center text-sm font-semibold text-teal-700 hover:underline">Compare packages</a>'
        : '';
@endphp

@section('content')
<div class="w-full">
    <p class="mb-6 max-w-3xl text-sm text-gray-500">
        Upload a utility bill, fuel invoice or receipt. We read every value, put each line under the right scope and
        calculate the CO₂e with the same factors as Measure. Nothing is saved until you check it and approve.
    </p>

    {{-- The layout shows success and error itself. --}}
    @if (session('info'))
        <div class="mb-4 rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-800" role="alert">{{ session('info') }}</div>
    @endif

    <div class="grid items-start gap-6 lg:grid-cols-5">
        <section class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm lg:col-span-3">
            @include('bills.partials.uploader', [
                'action' => route('bills.upload'),
                'blockedTitle' => $exhausted ? 'You have used all your bills' : null,
                'blockedBody' => $exhausted ? app(\App\Services\Bills\BillAllowance::class)->exhaustedMessage($allowance) : null,
                'blockedActions' => $exhausted ? $topUpForm . $upgradeLink : null,
            ])
        </section>

        <aside class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm lg:col-span-2">
            <p class="text-xs font-semibold uppercase tracking-wide text-teal-700">Smart inputs</p>
            @if ($allowance['unlimited'])
                <p class="mt-2 text-2xl font-bold text-gray-900">{{ number_format($allowance['used']) }} <span class="text-base font-medium text-gray-500">bills read</span></p>
                <p class="mt-1 text-sm text-gray-500">Unlimited on your package (fair use).</p>
            @else
                <p class="mt-2 text-2xl font-bold text-gray-900">
                    {{ number_format($allowance['used']) }} <span class="text-base font-medium text-gray-500">of {{ number_format($total) }} bills used</span>
                </p>
                <div class="mt-3 h-2 overflow-hidden rounded-full bg-gray-100">
                    <div class="h-full rounded-full {{ $pct >= 90 ? 'bg-red-500' : 'bg-teal-600' }}" style="width: {{ $pct }}%"></div>
                </div>
                <p class="mt-2 text-sm text-gray-600">
                    <strong>{{ number_format($allowance['remaining']) }}</strong> left
                    @if ($allowance['per_term'] && $allowance['term_end'])
                        until {{ $allowance['term_end']->format('d M Y') }}
                    @endif
                </p>
            @endif

            <dl class="mt-4 space-y-1 border-t border-gray-100 pt-4 text-sm text-gray-600">
                @if ($allowance['per_term'])
                    <div class="flex justify-between"><dt>Included in your package</dt><dd class="font-medium text-gray-900">{{ $allowance['unlimited'] ? 'Unlimited' : number_format($allowance['included']) . ' / year' }}</dd></div>
                    @if ($allowance['top_up'] > 0)
                        <div class="flex justify-between"><dt>Top-ups this term</dt><dd class="font-medium text-gray-900">+{{ number_format($allowance['top_up']) }}</dd></div>
                    @endif
                    @if ($allowance['term_start'])
                        <div class="flex justify-between"><dt>Term</dt><dd>{{ $allowance['term_start']->format('d M Y') }} – {{ $allowance['term_end']?->format('d M Y') }}</dd></div>
                    @endif
                @else
                    <div class="flex justify-between"><dt>Free package</dt><dd class="font-medium text-gray-900">{{ $allowance['included'] }} bills to try</dd></div>
                @endif
                <div class="pt-1 text-xs text-gray-400">A bill counts once it is read. A bill we could not read does not count, and uploading the same file again uses nothing.</div>
            </dl>

            @if (!$exhausted)
                @if ($offerTopUp && $pct !== null && $pct >= 75)
                    {!! $topUpForm !!}
                @elseif ($offerTopUp)
                    <form method="POST" action="{{ route('bills.top-up') }}" class="mt-4">
                        @csrf
                        <button class="text-sm font-semibold text-teal-700 hover:underline">Need more? {{ $topUpLabel }}</button>
                    </form>
                @elseif (!$allowance['per_term'] && $offerUpgrade)
                    <a href="{{ route('subscriptions.upgrade') }}" class="mt-4 inline-block text-sm font-semibold text-teal-700 hover:underline">Paid packages include 60 to 1,200 bills a year</a>
                @endif
            @endif
        </aside>
    </div>

    <section class="mt-8">
        <h2 class="text-lg font-semibold text-gray-900">Your bills</h2>
        @if ($bills->isEmpty())
            <p class="mt-3 rounded-xl border border-dashed border-gray-300 bg-white px-6 py-8 text-center text-sm text-gray-500">No bills yet. Upload your first one above.</p>
        @else
            <div class="mt-3 overflow-x-auto rounded-xl border border-gray-200 bg-white">
                <table class="min-w-full divide-y divide-gray-100 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                        <tr>
                            <th class="px-4 py-3">Bill</th>
                            <th class="px-4 py-3">Period</th>
                            <th class="px-4 py-3 text-right">kg CO₂e</th>
                            <th class="px-4 py-3">Saved to</th>
                            <th class="px-4 py-3">Uploaded</th>
                            <th class="px-4 py-3">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($bills as $bill)
                            @php
                                $data = $bill->data();
                                $kg = $bill->calculation['totals']['total_kg'] ?? null;
                            @endphp
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-3">
                                    <a href="{{ route('bills.show', $bill->id) }}" class="font-medium text-gray-900 hover:text-teal-700 hover:underline">{{ $data['supplier_name'] ?? $bill->original_name }}</a>
                                    <div class="max-w-xs truncate text-xs text-gray-500">{{ $bill->original_name }}</div>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-gray-600">
                                    @if (!empty($data['period_start']) && !empty($data['period_end']))
                                        {{ \Carbon\Carbon::parse($data['period_start'])->format('d M') }} – {{ \Carbon\Carbon::parse($data['period_end'])->format('d M Y') }}
                                    @else
                                        –
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-right font-medium text-gray-900">{{ $kg !== null ? number_format($kg, 1) : '–' }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $bill->isSaved() ? ($bill->location?->name ?? '–') . ' · FY' . $bill->fiscal_year : '–' }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-gray-600">{{ $bill->created_at->format('d M Y') }}<div class="text-xs text-gray-400">{{ $bill->user?->name ?? $bill->uploaded_by }}</div></td>
                                <td class="px-4 py-3"><span class="rounded-full px-2.5 py-1 text-xs font-medium {{ $statusStyles[$bill->status] ?? '' }}">{{ $statusLabels[$bill->status] ?? $bill->status }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $bills->links() }}</div>
        @endif
    </section>
</div>
@endsection
