@extends('admin.layouts.app')

@section('title', 'Smart inputs leads | MENetZero')
@section('page-title', 'Smart inputs leads')

@section('content')
    <div class="grid grid-cols-2 md:grid-cols-5 gap-4 mb-6">
        @foreach ([
            ['Sign-ups', number_format($stats['leads'])],
            ['Email verified', number_format($stats['verified'])],
            ['Bills uploaded', number_format($stats['bills'])],
            ['Bills approved', number_format($stats['approved'])],
            ['AI cost', '$' . number_format($stats['cost'], 2)],
        ] as [$label, $value])
            <div class="bg-white shadow rounded-lg p-4">
                <p class="text-xs font-medium uppercase tracking-wide text-gray-500">{{ $label }}</p>
                <p class="mt-1 text-2xl font-semibold text-gray-900">{{ $value }}</p>
            </div>
        @endforeach
    </div>

    <div class="bg-white shadow rounded-lg">
        <div class="px-4 py-3 border-b border-gray-200 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-lg font-medium text-gray-900">Visitors who tried bill reading</h2>
                <p class="text-xs text-gray-500 mt-1">
                    From the public <a href="{{ route('smart-inputs.index') }}" target="_blank" class="text-purple-600 hover:underline">/smart-inputs</a> page.
                    Bills a visitor removed are still listed here.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <form method="GET" class="flex items-center gap-2">
                    <input type="search" name="q" value="{{ $search }}" placeholder="Name, company, email, phone"
                           class="w-56 rounded-lg border border-gray-300 px-3 py-2 text-sm">
                    <select name="show" class="rounded-lg border border-gray-300 px-3 py-2 text-sm" onchange="this.form.submit()">
                        <option value="">All sign-ups</option>
                        <option value="verified" @selected(request('show') === 'verified')>Email verified</option>
                        <option value="uploaded" @selected(request('show') === 'uploaded')>Uploaded a bill</option>
                    </select>
                    <button class="rounded-lg border border-gray-300 px-3 py-2 text-sm hover:bg-gray-50">Search</button>
                </form>
                <a href="{{ route('admin.smart-inputs.export') }}" class="bg-purple-600 hover:bg-purple-700 text-white px-4 py-2 rounded-lg text-sm font-medium">Export CSV</a>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-2 text-left font-medium text-gray-500">Name</th>
                        <th class="px-4 py-2 text-left font-medium text-gray-500">Company</th>
                        <th class="px-4 py-2 text-left font-medium text-gray-500">Email</th>
                        <th class="px-4 py-2 text-left font-medium text-gray-500">WhatsApp</th>
                        <th class="px-4 py-2 text-left font-medium text-gray-500">Bills</th>
                        <th class="px-4 py-2 text-left font-medium text-gray-500">AI cost</th>
                        <th class="px-4 py-2 text-left font-medium text-gray-500">Came from</th>
                        <th class="px-4 py-2 text-left font-medium text-gray-500">Signed up</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse ($leads as $lead)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-2">
                                <a href="{{ route('admin.smart-inputs.show', $lead) }}" class="font-medium text-purple-700 hover:underline">{{ $lead->name }}</a>
                            </td>
                            <td class="px-4 py-2">{{ $lead->company_name }}</td>
                            <td class="px-4 py-2">
                                <a href="mailto:{{ $lead->email }}" class="hover:underline">{{ $lead->email }}</a>
                                @unless ($lead->isVerified())
                                    <span class="ml-1 rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-600">not verified</span>
                                @endunless
                            </td>
                            <td class="px-4 py-2 whitespace-nowrap">
                                @if ($url = $lead->whatsappUrl())
                                    <a href="{{ $url }}" target="_blank" rel="noopener" class="text-green-700 hover:underline">{{ $lead->phone }}</a>
                                @else
                                    {{ $lead->phone ?: '–' }}
                                @endif
                            </td>
                            <td class="px-4 py-2">{{ $lead->bills_count }}@if ($lead->approved_count) <span class="text-xs text-green-700">({{ $lead->approved_count }} approved)</span>@endif</td>
                            <td class="px-4 py-2">{{ $lead->cost_usd ? '$' . number_format((float) $lead->cost_usd, 3) : '–' }}</td>
                            <td class="px-4 py-2 text-xs text-gray-600">{{ collect([$lead->utm_source, $lead->utm_campaign])->filter()->implode(' / ') ?: ($lead->referrer ? parse_url($lead->referrer, PHP_URL_HOST) : 'direct') }}</td>
                            <td class="px-4 py-2 text-xs text-gray-600 whitespace-nowrap">{{ $lead->created_at->format('d M Y, H:i') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-4 py-6 text-center text-gray-500">{{ $search !== '' ? 'No leads match.' : 'No one has signed up yet.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($leads->hasPages())
            <div class="px-4 py-3 border-t border-gray-200">{{ $leads->links() }}</div>
        @endif
    </div>
@endsection
