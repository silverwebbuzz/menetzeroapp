{{--
    The Full MRV add-on (sheets 3d1-4J) for this site and year, on the facility
    and Full MRV pages. Required at or above 25,000 t: until it is added the
    workbook cannot be downloaded, sent for approval or shared with a verifier.
    Below the threshold it is optional, and a saved full MRV is left out of the
    workbook without it. A managed client's consultant buys it from the
    agency's EAD board, so a managed company is pointed there instead.

    Data: $fullMrvAccess, $canBuyFullMrv, $managed, $location, $year, $facility
--}}
@php
    $fm = $fullMrvAccess;
    $price = 'AED ' . number_format($fm['price']);
@endphp

@if($fm['state'] === 'required')
    <div class="border border-red-200 bg-red-50 text-red-900 rounded-lg px-4 py-4 mb-6 flex flex-col md:flex-row md:items-center md:justify-between gap-3">
        <div class="text-sm">
            <p class="font-semibold">Full MRV needed for {{ $year }}</p>
            <p class="mt-1">
                At or above 25,000 tCO₂e, EAD needs the monitoring plan (sheets 3d1–4J) as well as the short declaration.
                You can prepare it now; to download the workbook, send it for approval or share it with a verifier, add Full MRV for this site and year.
            </p>
        </div>
        @if($managed)
            <p class="text-sm shrink-0 md:max-w-xs">Your consultant adds Full MRV for your sites from their EAD board.</p>
        @elseif($canBuyFullMrv)
            <form method="POST" action="{{ route('reports.ead.full-mrv.buy', $location->id) }}" class="shrink-0">
                @csrf
                <input type="hidden" name="year" value="{{ $year }}">
                <button type="submit" class="btn btn-primary">Add Full MRV · {{ $price }}</button>
                <p class="text-xs mt-1 text-red-800">One site, calendar year {{ $year }}. Included in Enterprise.</p>
            </form>
        @else
            <p class="text-sm shrink-0 md:max-w-xs">Ask your company owner or an admin to add Full MRV ({{ $price }} for this site and year).</p>
        @endif
    </div>
@elseif($fm['state'] === 'held')
    <div class="border border-emerald-200 bg-emerald-50 text-emerald-900 rounded-lg px-4 py-3 mb-6 text-sm">
        Full MRV added for {{ $year }} · {{ $fm['add_on']->sourceLabel() }}, {{ $fm['add_on']->created_at->format('d M Y') }}. Sheets 3d1–4J are filled in this site's workbook.
    </div>
@elseif($fm['state'] === 'included' && ($fm['required'] || !empty($facility->mrv)))
    <div class="border border-emerald-200 bg-emerald-50 text-emerald-900 rounded-lg px-4 py-3 mb-6 text-sm">
        Full MRV is included in your package for every Abu Dhabi site.
    </div>
@elseif($fm['state'] === 'optional' && !empty($facility->mrv))
    <div class="border border-gray-200 bg-gray-50 text-gray-800 rounded-lg px-4 py-3 mb-6 text-sm flex flex-col md:flex-row md:items-center md:justify-between gap-3">
        <p>Below the threshold the full MRV is optional. Your saved monitoring plan is left out of the workbook unless Full MRV is added for {{ $year }} ({{ $price }}).</p>
        @if(!$managed && $canBuyFullMrv)
            <form method="POST" action="{{ route('reports.ead.full-mrv.buy', $location->id) }}" class="shrink-0">
                @csrf
                <input type="hidden" name="year" value="{{ $year }}">
                <button type="submit" class="btn btn-secondary">Add Full MRV · {{ $price }}</button>
            </form>
        @endif
    </div>
@endif
