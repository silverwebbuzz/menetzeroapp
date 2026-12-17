{{-- Shared by the on-screen preview and the PDF so the two can never differ.
     Styling comes from the page that includes it (.iso-* classes). --}}
@php
    $fmt = fn ($t) => number_format((float) $t, 2);
    $settings = $report['settings'];
@endphp

<h2>1. Organisation and reporting period</h2>
<table class="iso-kv">
    <tr><th>Reporting organisation</th><td>{{ $report['company']->name }}</td></tr>
    <tr><th>Reporting period</th><td>Year {{ $report['fiscal_year'] }}</td></tr>
    <tr><th>Person responsible</th><td>{{ $settings?->iso_responsible_person ?: 'Not stated' }}</td></tr>
    <tr><th>Intended use and users</th><td>{{ $settings?->iso_intended_use ?: 'Not stated' }}</td></tr>
    <tr><th>Standard</th><td>Prepared with reference to {{ $report['standard'] }}</td></tr>
    <tr><th>Verification</th><td>
        {{ $report['verification_label'] ?? 'Not stated' }}@if(filled($settings?->iso_verifier)) — {{ $settings->iso_verifier }}@endif
    </td></tr>
</table>

<h2>2. Boundaries</h2>
<table class="iso-kv">
    <tr><th>Organisational boundary</th><td>{{ $report['boundary_label'] }} consolidation (clause 5.1)</td></tr>
    <tr><th>Facilities included</th><td>{{ $report['facilities']->count() }}</td></tr>
    <tr><th>Significance criteria for indirect emissions</th><td>{{ $settings?->iso_significance_criteria ?: 'Not stated' }}</td></tr>
</table>

@if($report['facilities']->isNotEmpty())
    <table class="iso-data">
        <thead><tr><th>Facility</th><th>Emirate</th><th class="num">Category 1</th><th class="num">Category 2</th><th class="num">Categories 3–6</th><th class="num">Total tCO₂e</th></tr></thead>
        <tbody>
            @foreach($report['facilities'] as $facility)
                <tr>
                    <td>{{ $facility['name'] }}</td>
                    <td>{{ $facility['emirate'] }}</td>
                    <td class="num">{{ $fmt($facility['direct_tonnes']) }}</td>
                    <td class="num">{{ $fmt($facility['energy_tonnes']) }}</td>
                    <td class="num">{{ $fmt($facility['other_tonnes']) }}</td>
                    <td class="num">{{ $fmt($facility['total_tonnes']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

<h2>3. GHG emissions by category</h2>
<table class="iso-data">
    <thead><tr><th>ISO 14064-1 category</th><th class="num">tCO₂e</th><th class="num">Uncertainty</th><th class="num">Entries</th></tr></thead>
    <tbody>
        @foreach($report['categories'] as $category)
            <tr>
                <td><strong>Category {{ $category['number'] }}</strong> — {{ $category['label'] }}</td>
                <td class="num">{{ $fmt($category['tonnes']) }}</td>
                <td class="num">{{ $category['uncertainty_percent'] !== null ? '±' . $category['uncertainty_percent'] . '%' : '—' }}</td>
                <td class="num">{{ $category['entry_count'] }}</td>
            </tr>
            @foreach($category['sources'] as $source)
                <tr class="iso-sub">
                    <td>{{ $source['source'] }}@if($source['scope3_category']) <span class="iso-muted">(GHG Protocol Scope 3 Cat {{ $source['scope3_category'] }})</span>@endif</td>
                    <td class="num">{{ $fmt($source['tonnes']) }}</td>
                    <td></td><td></td>
                </tr>
            @endforeach
        @endforeach
        <tr class="iso-total"><td>Total direct emissions (Category 1)</td><td class="num">{{ $fmt($report['direct_tonnes']) }}</td><td></td><td></td></tr>
        <tr class="iso-total"><td>Total indirect emissions (Categories 2–6)</td><td class="num">{{ $fmt($report['indirect_tonnes']) }}</td><td></td><td></td></tr>
        <tr class="iso-total"><td>Total GHG emissions</td><td class="num">{{ $fmt($report['total_tonnes']) }}</td><td class="num">±{{ $report['uncertainty']['total_percent'] }}%</td><td class="num">{{ $report['entry_count'] }}</td></tr>
    </tbody>
</table>

<h2>4. Emissions by greenhouse gas</h2>
@if($report['gas_totals'] === [])
    <p class="iso-muted">No emissions recorded.</p>
@else
    <table class="iso-data">
        <thead><tr><th>Gas</th><th class="num">tCO₂e</th></tr></thead>
        <tbody>
            @foreach($report['gas_totals'] as $gas => $tonnes)
                <tr><td>{{ $gas }}</td><td class="num">{{ $fmt($tonnes) }}</td></tr>
            @endforeach
        </tbody>
    </table>
    <p class="iso-muted">
        Converted to CO₂e with IPCC {{ $report['gwp_version'] }} 100-year GWPs.
        @if(isset($report['gas_totals']['Not split by gas']))
            "Not split by gas" covers entries whose emission factor is published as a single CO₂e value.
        @endif
    </p>
@endif

<table class="iso-kv">
    <tr><th>Biogenic CO₂ (included above)</th><td>{{ $fmt($report['biogenic_tonnes']) }} tCO₂e</td></tr>
    <tr><th>GHG removals</th><td>None quantified for this period.</td></tr>
</table>

<h2>5. Base year</h2>
<table class="iso-kv">
    <tr><th>Base year</th><td>{{ $settings?->base_year ?: 'Not set' }}</td></tr>
    <tr><th>Reason for choice</th><td>{{ $settings?->base_year_rationale ?: 'Not stated' }}</td></tr>
    <tr><th>Recalculation policy</th><td>
        {{ $settings?->recalculation_policy ?: 'Not stated' }}
        @if($settings?->recalculation_threshold_percent !== null)
            (significance threshold {{ rtrim(rtrim(number_format((float) $settings->recalculation_threshold_percent, 2), '0'), '.') }}% of base-year emissions)
        @endif
    </td></tr>
</table>

<h2>6. Quantification methodology</h2>
<p>
    Emissions are calculated as activity data × emission factor for each entry, using IPCC {{ $report['gwp_version'] }}
    global warming potentials. Grid electricity uses the factor for the emirate where each facility is located and the
    reporting year. Emission factor sources used:
</p>
<table class="iso-data">
    <thead><tr><th>Source</th><th>Reference</th><th class="num">Entries</th><th class="num">tCO₂e</th></tr></thead>
    <tbody>
        @forelse($report['factor_sources'] as $source)
            <tr>
                <td>{{ $source['standard'] }}</td>
                <td>{{ $source['reference'] }}</td>
                <td class="num">{{ $source['entry_count'] }}</td>
                <td class="num">{{ $fmt($source['tonnes']) }}</td>
            </tr>
        @empty
            <tr><td colspan="4" class="iso-muted">No entries.</td></tr>
        @endforelse
    </tbody>
</table>

<h2>7. Uncertainty assessment</h2>
<p>
    Overall uncertainty is estimated at <strong>±{{ $report['uncertainty']['total_percent'] }}%</strong>
    (±{{ $fmt($report['uncertainty']['total_tonnes']) }} tCO₂e), combining activity-data and emission-factor
    uncertainty for each entry and adding independent entries in quadrature (IPCC 2006 Vol. 1, Approach 1).
</p>
<table class="iso-data">
    <thead><tr><th>Assumption</th><th class="num">±%</th></tr></thead>
    <tbody>
        <tr><td>Activity data (quantities from meters, invoices, records){{ $report['uncertainty']['activity_is_default'] ? ' — default' : '' }}</td><td class="num">{{ rtrim(rtrim(number_format($report['uncertainty']['activity_percent'], 2), '0'), '.') }}</td></tr>
        <tr><td>Fuel combustion emission factors</td><td class="num">{{ $report['uncertainty']['factor_percent']['combustion'] }}</td></tr>
        <tr><td>Refrigerant leakage (fugitive) estimates</td><td class="num">{{ $report['uncertainty']['factor_percent']['fugitive'] }}</td></tr>
        <tr><td>Grid electricity emission factors</td><td class="num">{{ $report['uncertainty']['factor_percent']['grid'] }}</td></tr>
        <tr><td>Supplier-specific or custom factors</td><td class="num">{{ $report['uncertainty']['factor_percent']['supplier'] }}</td></tr>
        <tr><td>Indirect (value chain) emissions, activity-based</td><td class="num">{{ $report['uncertainty']['factor_percent']['activity_based'] }}</td></tr>
        <tr><td>Spend-based estimates</td><td class="num">{{ $report['uncertainty']['factor_percent']['spend_based'] }}</td></tr>
    </tbody>
</table>
<p class="iso-muted">Factor values are screening estimates within IPCC default ranges, not measured for this organisation.</p>
@if(filled($report['uncertainty']['notes']))
    <p>{{ $report['uncertainty']['notes'] }}</p>
@endif

<h2>8. Exclusions</h2>
@if($report['exclusions']->isEmpty())
    <p>No indirect emission categories are excluded.</p>
@else
    <table class="iso-data">
        <thead><tr><th>Excluded source</th><th class="num">ISO category</th><th>Reason</th></tr></thead>
        <tbody>
            @foreach($report['exclusions'] as $row)
                <tr><td>{{ $row['source'] }}</td><td class="num">{{ $row['iso_category'] }}</td><td>{{ $row['reason'] }}</td></tr>
            @endforeach
        </tbody>
    </table>
@endif

<h2>9. Category mapping</h2>
<p class="iso-muted">
    Category 1 = GHG Protocol Scope 1; Category 2 = Scope 2. Scope 3 categories are placed as follows.
</p>
<table class="iso-data">
    <thead><tr><th>GHG Protocol Scope 3 category</th><th class="num">ISO 14064-1 category</th></tr></thead>
    <tbody>
        @foreach($report['scope3_mapping'] as $row)
            <tr><td>{{ $row['scope3'] }}</td><td class="num">{{ $row['iso'] }}</td></tr>
        @endforeach
    </tbody>
</table>
