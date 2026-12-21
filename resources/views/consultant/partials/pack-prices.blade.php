{{-- Read from the plan matrix, so these are always the prices the checkout charges. --}}
@php
    $minSlots = \App\Data\ConsultantAgencyPlanMatrix::MIN_SLOTS;
    $rows = [];
    $volumeFrom = \App\Data\ConsultantAgencyPlanMatrix::VOLUME_FROM;
    foreach (\App\Data\ConsultantAgencyPlanMatrix::SLOT_PRICING as $code => $rates) {
        $rows[] = [
            'name' => \App\Data\PlanEntitlementDefaults::forPlanCode(\App\Data\ConsultantAgencyPlanMatrix::clientDepthForConsultantPlan($code))['plan_name'],
            'direct' => \App\Data\ConsultantAgencyPlanMatrix::forPlanCode($code)['client_list_price_aed'],
            'standard' => $rates['standard'],
            'volume' => $rates['volume'],
            'first' => \App\Data\ConsultantAgencyPlanMatrix::slotPriceAed($code, $minSlots),
        ];
    }
@endphp
<div class="mkt-table-wrap max-w-3xl mx-auto">
    <table class="mkt-table" style="min-width: 0;">
        <thead>
            <tr>
                <th>Per year, excluding VAT</th>
                @foreach($rows as $row)<th>{{ $row['name'] }}</th>@endforeach
            </tr>
        </thead>
        <tbody>
            <tr><td>Each new client, up to {{ $volumeFrom - 1 }} in total</td>@foreach($rows as $row)<td><strong>AED {{ number_format($row['standard']) }}</strong></td>@endforeach</tr>
            <tr><td>Each new client, once your total is {{ $volumeFrom }} or more</td>@foreach($rows as $row)<td><strong>AED {{ number_format($row['volume']) }}</strong></td>@endforeach</tr>
            <tr><td>First order, at least {{ $minSlots }} clients</td>@foreach($rows as $row)<td>AED {{ number_format($row['first']) }}</td>@endforeach</tr>
            <tr><td>What a company pays if it buys direct</td>@foreach($rows as $row)<td>AED {{ number_format($row['direct']) }}</td>@endforeach</tr>
        </tbody>
    </table>
</div>
