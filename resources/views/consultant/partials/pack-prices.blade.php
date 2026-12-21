{{-- Read from the plan matrix, so these are always the prices the checkout charges. --}}
@php
    $minSlots = \App\Data\ConsultantAgencyPlanMatrix::MIN_SLOTS;
    $rows = [];
    foreach (\App\Data\ConsultantAgencyPlanMatrix::SLOT_PRICING as $code => $bands) {
        $rows[] = [
            'name' => \App\Data\PlanEntitlementDefaults::forPlanCode(\App\Data\ConsultantAgencyPlanMatrix::clientDepthForConsultantPlan($code))['plan_name'],
            'direct' => \App\Data\ConsultantAgencyPlanMatrix::forPlanCode($code)['client_list_price_aed'],
            'block' => $bands['block5'],
            'single' => $bands['single'],
            'first' => \App\Data\ConsultantAgencyPlanMatrix::extraSlotPriceAed($code, $minSlots),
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
            <tr><td>Your price per client, in blocks of 5</td>@foreach($rows as $row)<td><strong>AED {{ number_format($row['block']) }}</strong></td>@endforeach</tr>
            <tr><td>Each extra client in the same order</td>@foreach($rows as $row)<td>AED {{ number_format($row['single']) }}</td>@endforeach</tr>
            <tr><td>Smallest order: {{ $minSlots }} clients</td>@foreach($rows as $row)<td>AED {{ number_format($row['first']) }}</td>@endforeach</tr>
            <tr><td>What a company pays if it buys direct</td>@foreach($rows as $row)<td>AED {{ number_format($row['direct']) }}</td>@endforeach</tr>
        </tbody>
    </table>
</div>
