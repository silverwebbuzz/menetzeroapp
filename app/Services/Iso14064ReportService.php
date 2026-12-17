<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CompanyReportingSetting;
use App\Models\MeasurementData;
use Illuminate\Support\Collection;

/**
 * Organisation-level GHG report in the ISO 14064-1:2018 format.
 *
 * Built from the same measurement_data as the GHG Protocol inventory, so the
 * two can never disagree on a number: ISO only regroups it (Categories 1-6
 * instead of Scopes 1-3) and adds the disclosures clause 9.3 asks for that the
 * GHG Protocol report does not show -- emissions per gas, uncertainty, and an
 * explicit list of what was excluded and why.
 */
class Iso14064ReportService
{
    public const STANDARD = 'ISO 14064-1:2018';

    public const CATEGORIES = [
        1 => 'Direct GHG emissions and removals',
        2 => 'Indirect GHG emissions from imported energy',
        3 => 'Indirect GHG emissions from transportation',
        4 => 'Indirect GHG emissions from products used by the organization',
        5 => 'Indirect GHG emissions associated with the use of products from the organization',
        6 => 'Indirect GHG emissions from other sources',
    ];

    /**
     * GHG Protocol Scope 3 category => ISO 14064-1 category, following the
     * mapping commonly used with Annex B. Printed in the report so a verifier
     * can see exactly how each Scope 3 line was placed.
     */
    public const SCOPE3_TO_ISO = [
        1 => 4, 2 => 4, 3 => 4, 4 => 3, 5 => 4,
        6 => 3, 7 => 3, 8 => 4, 9 => 3, 10 => 5,
        11 => 5, 12 => 5, 13 => 5, 14 => 6, 15 => 6,
    ];

    /** Quick-input sources that are not named "Cat N – ..." in their subcategory. */
    private const SLUG_TO_SCOPE3 = [
        'purchased-goods' => 1, 'capital-goods' => 2, 'fuel-energy-related' => 3,
        'upstream-transport' => 4, 'waste-operations' => 5, 'business-travel' => 6,
        'flights' => 6, 'employee-commuting' => 7, 'public-transport' => 7,
        'home-workers' => 7, 'upstream-leased' => 8, 'downstream-transport' => 9,
        'processing-sold' => 10, 'use-sold' => 11, 'end-of-life' => 12,
        'downstream-leased' => 13, 'franchises' => 14, 'investments' => 15,
    ];

    public const GASES = ['CO₂', 'CH₄', 'N₂O', 'HFCs / PFCs', 'SF₆', 'NF₃', 'Not split by gas'];

    /**
     * Factor / method uncertainty (±%, roughly a 95% interval) used when no
     * better figure is known. Screening values in line with IPCC 2006 Vol. 1
     * ch. 3 ranges; the report prints them as assumptions, not measurements.
     */
    public const FACTOR_UNCERTAINTY = [
        'combustion' => 5.0,      // fuel CO2 factors are tightly known
        'fugitive' => 30.0,       // refrigerant leakage is estimated, not metered
        'grid' => 10.0,           // published grid intensities
        'supplier' => 10.0,       // supplier-specific or custom factor
        'activity_based' => 20.0, // Scope 3 with physical units
        'spend_based' => 50.0,    // EEIO / spend intensities
        'no_factor' => 50.0,
    ];

    public function __construct(
        protected GridRegionResolver $gridRegions,
    ) {}

    public function build(Company $company, int $fiscalYear): array
    {
        $settings = CompanyReportingSetting::where('company_id', $company->id)
            ->where('fiscal_year', $fiscalYear)
            ->first();

        $activityUncertainty = $settings?->iso_activity_uncertainty_percent !== null
            ? (float) $settings->iso_activity_uncertainty_percent
            : CompanyReportingSetting::ISO_DEFAULT_ACTIVITY_UNCERTAINTY;

        $entries = MeasurementData::with([
            'emissionSource:id,name,scope,subcategory,quick_input_slug',
            'emissionFactor:id,unit,source_standard,source_reference',
            'measurement:id,location_id,fiscal_year',
            'measurement.location:id,company_id,name,city',
        ])
            ->whereHas('measurement', fn ($q) => $q->where('fiscal_year', $fiscalYear)
                ->whereHas('location', fn ($l) => $l->where('company_id', $company->id)))
            ->where('calculated_co2e', '>', 0)
            ->get()
            ->map(fn (MeasurementData $row) => $this->describe($row, $activityUncertainty));

        $categories = $this->buildCategories($entries);
        $totalKg = (float) $entries->sum('kg');
        $totalUncertaintyKg = $this->combine($entries->pluck('uncertainty_kg'));

        $report = [
            'standard' => self::STANDARD,
            'company' => $company,
            'fiscal_year' => $fiscalYear,
            'generated_at' => now()->format('d M Y'),
            'settings' => $settings,
            'boundary_label' => CompanyReportingSetting::BOUNDARIES[$settings?->organisational_boundary ?? 'operational_control'] ?? 'Operational control',
            'verification_label' => CompanyReportingSetting::ISO_VERIFICATION_STATUSES[$settings?->iso_verification_status ?? ''] ?? null,
            'gwp_version' => $settings?->gwp_version ?? 'AR6',
            'has_data' => $entries->isNotEmpty(),
            'entry_count' => $entries->count(),
            'categories' => $categories,
            'total_kg' => $totalKg,
            'total_tonnes' => GhgReportService::kgToTonnes($totalKg),
            'direct_tonnes' => GhgReportService::kgToTonnes($categories[1]['kg']),
            'indirect_tonnes' => GhgReportService::kgToTonnes($totalKg - $categories[1]['kg']),
            'gas_totals' => $this->gasTotals($entries),
            'biogenic_tonnes' => GhgReportService::kgToTonnes((float) $entries->where('is_biogenic', true)->sum('kg')),
            'uncertainty' => [
                'activity_percent' => $activityUncertainty,
                'activity_is_default' => $settings?->iso_activity_uncertainty_percent === null,
                'factor_percent' => self::FACTOR_UNCERTAINTY,
                'total_tonnes' => GhgReportService::kgToTonnes($totalUncertaintyKg),
                'total_percent' => $totalKg > 0 ? round($totalUncertaintyKg / $totalKg * 100, 1) : 0.0,
                'notes' => $settings?->iso_uncertainty_notes,
            ],
            'facilities' => $this->buildFacilities($entries),
            'factor_sources' => $this->buildFactorSources($entries),
            'exclusions' => $this->buildExclusions($settings, $entries),
            'scope3_mapping' => collect(CompanyReportingSetting::SCOPE3_CATEGORIES)
                ->map(fn ($label, $cat) => ['scope3' => $label, 'iso' => self::SCOPE3_TO_ISO[$cat]])
                ->values(),
        ];

        $report['missing'] = $this->missingDisclosures($report, $entries);

        return $report;
    }

    /** One entry reduced to what the ISO report needs. */
    private function describe(MeasurementData $row, float $activityUncertainty): array
    {
        $kg = (float) $row->calculated_co2e;
        $scope3Category = $row->scope === 'Scope 3' ? $this->scope3CategoryOf($row) : null;
        $factorKey = $this->factorUncertaintyKey($row);
        $relative = sqrt($activityUncertainty ** 2 + self::FACTOR_UNCERTAINTY[$factorKey] ** 2);

        return [
            'kg' => $kg,
            'scope' => $row->scope,
            'iso_category' => match ($row->scope) {
                'Scope 1' => 1,
                'Scope 2' => 2,
                default => $scope3Category ? self::SCOPE3_TO_ISO[$scope3Category] : 6,
            },
            'scope3_category' => $scope3Category,
            'source' => $row->emissionSource->name ?? 'Unknown source',
            'gases' => $this->gasSplit($row, $kg),
            'factor_key' => $factorKey,
            'uncertainty_kg' => $kg * $relative / 100,
            'is_biogenic' => (bool) $row->is_biogenic,
            'location' => $row->measurement?->location,
            'factor_standard' => $this->factorStandardOf($row),
            'factor_reference' => $this->factorReferenceOf($row),
        ];
    }

    private function scope3CategoryOf(MeasurementData $row): ?int
    {
        $subcategory = (string) ($row->emissionSource->subcategory ?? '');
        if (preg_match('/^Cat\s*(\d{1,2})\b/i', $subcategory, $m) && isset(self::SCOPE3_TO_ISO[(int) $m[1]])) {
            return (int) $m[1];
        }

        return self::SLUG_TO_SCOPE3[$row->emissionSource->quick_input_slug ?? ''] ?? null;
    }

    /**
     * Emissions per gas in kg CO2e. The per-gas columns are only trusted when
     * they add up to the entry's total: DESNZ factors store each gas already in
     * CO2e, but older factors may not, and a split that does not reconcile is
     * worse than none. Refrigerant entries are F-gases by definition.
     */
    private function gasSplit(MeasurementData $row, float $kg): array
    {
        $gasType = strtoupper((string) $row->gas_type);
        if ($gasType !== '') {
            $gas = match (true) {
                str_contains($gasType, 'SF6') => 'SF₆',
                str_contains($gasType, 'NF3') => 'NF₃',
                str_contains($gasType, '744'), $gasType === 'CO2' => 'CO₂',
                default => 'HFCs / PFCs',
            };

            return [$gas => $kg];
        }

        $co2 = (float) $row->co2_emissions;
        $ch4 = (float) $row->ch4_emissions;
        $n2o = (float) $row->n2o_emissions;
        $sum = $co2 + $ch4 + $n2o;

        if ($sum > 0 && abs($sum - $kg) <= max(0.01 * $kg, 0.000001)) {
            // Spread rounding so the split adds back to the entry exactly.
            $scale = $kg / $sum;

            return array_filter(['CO₂' => $co2 * $scale, 'CH₄' => $ch4 * $scale, 'N₂O' => $n2o * $scale]);
        }

        return ['Not split by gas' => $kg];
    }

    private function factorUncertaintyKey(MeasurementData $row): string
    {
        if ((float) $row->supplier_emission_factor > 0) {
            return 'supplier';
        }

        $factor = $row->emissionFactor;
        if (!$factor) {
            return 'no_factor';
        }

        $unit = strtolower(trim((string) $factor->unit));
        if (in_array($unit, ['aed', 'usd', '$', 'per aed', 'per usd'], true)
            || strtoupper((string) $factor->source_standard) === 'CUSTOM') {
            return 'spend_based';
        }

        return match ($row->scope) {
            'Scope 1' => filled($row->gas_type) ? 'fugitive' : 'combustion',
            'Scope 2' => 'grid',
            default => 'activity_based',
        };
    }

    private function factorStandardOf(MeasurementData $row): string
    {
        if ((float) $row->supplier_emission_factor > 0) {
            return 'Supplier / custom factor';
        }

        return $row->emissionFactor->source_standard ?? ($row->calculation_method ?: 'Not recorded');
    }

    private function factorReferenceOf(MeasurementData $row): string
    {
        if ((float) $row->supplier_emission_factor > 0) {
            return 'Entered by the organisation for this entry';
        }

        return $row->emissionFactor->source_reference ?? '—';
    }

    /** Independent uncertainties add in quadrature (IPCC Approach 1). */
    private function combine(Collection $absolute): float
    {
        return sqrt($absolute->sum(fn ($u) => $u ** 2));
    }

    private function buildCategories(Collection $entries): array
    {
        $categories = [];

        foreach (self::CATEGORIES as $number => $label) {
            $rows = $entries->where('iso_category', $number);
            $kg = (float) $rows->sum('kg');
            $uncertaintyKg = $this->combine($rows->pluck('uncertainty_kg'));

            $categories[$number] = [
                'number' => $number,
                'label' => $label,
                'kg' => $kg,
                'tonnes' => GhgReportService::kgToTonnes($kg),
                'uncertainty_tonnes' => GhgReportService::kgToTonnes($uncertaintyKg),
                'uncertainty_percent' => $kg > 0 ? round($uncertaintyKg / $kg * 100, 1) : null,
                'entry_count' => $rows->count(),
                'sources' => $rows->groupBy('source')
                    ->map(fn ($group, $source) => [
                        'source' => $source,
                        'scope3_category' => $group->first()['scope3_category'],
                        'tonnes' => GhgReportService::kgToTonnes((float) $group->sum('kg')),
                    ])
                    ->sortByDesc('tonnes')
                    ->values(),
                'gases' => $this->gasTotals($rows),
            ];
        }

        return $categories;
    }

    /** Tonnes CO2e per gas, in a fixed order, zero-valued gases dropped. */
    private function gasTotals(Collection $entries): array
    {
        $totals = array_fill_keys(self::GASES, 0.0);
        foreach ($entries as $entry) {
            foreach ($entry['gases'] as $gas => $kg) {
                $totals[$gas] += $kg;
            }
        }

        return array_map(
            fn ($kg) => GhgReportService::kgToTonnes($kg),
            array_filter($totals, fn ($kg) => $kg > 0)
        );
    }

    private function buildFacilities(Collection $entries): Collection
    {
        return $entries->groupBy(fn ($entry) => $entry['location']?->id ?? 0)
            ->map(function ($rows) {
                $location = $rows->first()['location'];

                return [
                    'name' => $location->name ?? 'Unknown location',
                    'emirate' => $this->gridRegions->emirateFor($location) ?? '—',
                    'direct_tonnes' => GhgReportService::kgToTonnes((float) $rows->where('iso_category', 1)->sum('kg')),
                    'energy_tonnes' => GhgReportService::kgToTonnes((float) $rows->where('iso_category', 2)->sum('kg')),
                    'other_tonnes' => GhgReportService::kgToTonnes((float) $rows->where('iso_category', '>', 2)->sum('kg')),
                    'total_tonnes' => GhgReportService::kgToTonnes((float) $rows->sum('kg')),
                ];
            })
            ->sortByDesc('total_tonnes')
            ->values();
    }

    private function buildFactorSources(Collection $entries): Collection
    {
        return $entries->groupBy(fn ($entry) => $entry['factor_standard'] . '|' . $entry['factor_reference'])
            ->map(fn ($rows) => [
                'standard' => $rows->first()['factor_standard'],
                'reference' => $rows->first()['factor_reference'],
                'entry_count' => $rows->count(),
                'tonnes' => GhgReportService::kgToTonnes((float) $rows->sum('kg')),
            ])
            ->sortByDesc('tonnes')
            ->values();
    }

    /**
     * Clause 9.3.1 asks for every excluded source and why. Scope 3 categories
     * the company chose not to report come from its coverage policy; a
     * category it included but has no data for is listed too, because an
     * empty line in the report is otherwise indistinguishable from a zero.
     */
    private function buildExclusions(?CompanyReportingSetting $settings, Collection $entries): Collection
    {
        $policy = collect($settings?->scope3_category_policy ?? CompanyReportingSetting::defaultScope3Policy())
            ->keyBy('category');
        $reported = $entries->pluck('scope3_category')->filter()->unique()->all();

        return collect(CompanyReportingSetting::SCOPE3_CATEGORIES)
            ->map(function ($label, $cat) use ($policy, $reported) {
                if (in_array($cat, $reported, true)) {
                    return null;
                }

                $row = $policy->get($cat, ['included' => false, 'reason' => null]);
                $included = (bool) ($row['included'] ?? false);

                return [
                    'source' => $label,
                    'iso_category' => self::SCOPE3_TO_ISO[$cat],
                    'reason' => $included
                        ? 'Within the boundary, but no data recorded for this year'
                        : ($row['reason'] ?: 'No reason given'),
                    'has_reason' => $included || filled($row['reason'] ?? null),
                ];
            })
            ->filter()
            ->values();
    }

    /** What a verifier would ask for that the report cannot yet show. */
    private function missingDisclosures(array $report, Collection $entries): array
    {
        $settings = $report['settings'];
        $missing = [];

        if (!$report['has_data']) {
            $missing[] = "No emissions recorded for {$report['fiscal_year']}.";
        }
        if (!$settings) {
            $missing[] = "Reporting settings have not been saved for {$report['fiscal_year']} (boundary, base year, GWP).";
        }
        if (blank($settings?->base_year)) {
            $missing[] = 'Base year is not set (clause 6.4.1).';
        }
        if (blank($settings?->iso_intended_use)) {
            $missing[] = 'Intended use and users of the report are not stated (clause 9.3.1).';
        }
        if (blank($settings?->iso_responsible_person)) {
            $missing[] = 'Person responsible for the inventory is not named (clause 9.3.1).';
        }
        if (blank($settings?->iso_verification_status)) {
            $missing[] = 'Verification status is not stated (clause 9.3.1).';
        }
        if (blank($settings?->iso_significance_criteria)) {
            $missing[] = 'Significance criteria for indirect emissions are not stated (clause 5.2.3).';
        }
        if ($report['exclusions']->contains(fn ($row) => !$row['has_reason'])) {
            $missing[] = 'Some excluded indirect categories have no reason given.';
        }
        if ($entries->contains(fn ($entry) => $entry['factor_key'] === 'no_factor')) {
            $missing[] = 'Some entries have no emission factor recorded.';
        }
        if ($entries->contains(fn ($entry) => $entry['scope'] === 'Scope 3' && $entry['scope3_category'] === null)) {
            $missing[] = 'Some Scope 3 entries have no GHG Protocol category and were placed in Category 6.';
        }

        return $missing;
    }
}
