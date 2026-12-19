{{-- Right-hand panel once a bill can no longer be edited here. --}}
@if ($upload->isSaved())
    @php
        $entries = \App\Models\MeasurementData::with('emissionSource:id,name')
            ->whereIn('id', $upload->saved_entry_ids ?? [])
            ->get();
    @endphp
    <div class="rounded-xl border border-green-200 bg-white p-5">
        <div class="flex items-center gap-2">
            <span class="flex h-6 w-6 items-center justify-center rounded-full bg-green-600 text-xs font-bold text-white">✓</span>
            <h2 class="text-base font-semibold text-slate-900">Saved to your emissions</h2>
        </div>
        <p class="mt-2 text-sm text-slate-600">
            {{ $upload->location?->name ?? 'Location removed' }} · FY{{ $upload->fiscal_year }}
            · approved {{ $upload->saved_at->format('d M Y, H:i') }}{{ $upload->reviewer_name ? ' by ' . $upload->reviewer_name : '' }}
        </p>

        <ul class="mt-4 divide-y divide-slate-100 rounded-lg border border-slate-200 text-sm">
            @foreach ($entries as $entry)
                <li class="flex items-center justify-between gap-3 px-4 py-3">
                    <div>
                        <p class="font-medium text-slate-800">{{ $entry->emissionSource?->name ?? 'Entry' }} <span class="text-xs text-slate-500">{{ $entry->scope }}</span></p>
                        <p class="text-xs text-slate-500">{{ rtrim(rtrim(number_format((float) $entry->quantity, 3), '0'), '.') }} {{ $entry->unit }}</p>
                    </div>
                    <div class="text-right">
                        <p class="font-semibold text-slate-900">{{ number_format((float) $entry->calculated_co2e, 1) }} kg CO₂e</p>
                        <a href="{{ route('quick-input.view', $entry->id) }}" class="text-xs text-teal-700 hover:underline">Open entry</a>
                    </div>
                </li>
            @endforeach
        </ul>
        <p class="mt-3 text-xs text-slate-500">To change a figure, edit the entry in Measure. Saved it to the wrong place? Delete its entries there and you can approve this bill again. The bill is attached to each entry as evidence.</p>
    </div>
@else
    <div class="rounded-xl border border-slate-200 bg-white p-5 text-sm text-slate-600">
        You can view this bill. Someone who can add emissions data needs to check and approve it.
    </div>
@endif
