<?php

namespace App\Services\Bills;

use App\Models\EmissionFactor;
use App\Models\EmissionSourceMaster;
use App\Services\EmissionCalculationService;
use App\Services\GridRegionResolver;
use App\Support\CoolingUnit;
use Carbon\Carbon;

/**
 * Turns the lines read off a bill into a scope and kg CO2e.
 *
 * Factors come from emission_factors through the same selector Quick Input and
 * the bulk import use, so a bill gives the same figure as typing its numbers
 * in by hand. The model never supplies a factor or a scope.
 *
 * A factor is only used when its unit is one the bill's quantity can be
 * expressed in. The selector relaxes the unit when nothing matches, which is
 * right for forms but here would multiply litres by a per-tonne factor.
 */
class BillEmissionCalculator
{
    /**
     * Bill category => how it is accounted. `slug` is the emission source's
     * quick_input_slug; categories without one are reported but not calculated.
     */
    public const CATEGORIES = [
        'electricity' => [
            'label' => 'Purchased electricity', 'slug' => 'electricity', 'scope' => 'Scope 2',
            'note' => 'Scope 2, location-based: grid electricity bought from the utility.',
        ],
        'district_cooling' => [
            'label' => 'District cooling', 'slug' => 'heat-steam-cooling', 'fuel_type' => 'Cooling', 'scope' => 'Scope 2',
            'note' => 'Scope 2: purchased cooling from a district cooling provider.',
        ],
        'natural_gas' => [
            'label' => 'Natural gas', 'slug' => 'natural-gas', 'fuel_type' => 'Natural gas', 'scope' => 'Scope 1',
            'note' => 'Scope 1, stationary combustion: gas burned on site.',
        ],
        'lpg' => [
            'label' => 'LPG', 'slug' => 'fuel', 'fuel_type' => 'LPG', 'scope' => 'Scope 1',
            'note' => 'Scope 1, stationary combustion: LPG burned on site (kitchens, heaters, forklifts).',
        ],
        'diesel' => [
            'label' => 'Diesel', 'slug' => 'fuel', 'fuel_type' => 'Diesel (100% mineral diesel)', 'scope' => 'Scope 1',
            'note' => 'Scope 1: stationary (generators) or mobile (company vehicles) combustion. The per-litre factor is the same; confirm which on approval.',
        ],
        'petrol' => [
            'label' => 'Petrol', 'slug' => 'fuel', 'fuel_type' => 'Petrol (100% mineral petrol)', 'scope' => 'Scope 1',
            'note' => 'Scope 1, mobile combustion: fuel for company-owned or leased vehicles.',
        ],
        'fuel_oil' => [
            'label' => 'Fuel oil', 'slug' => 'fuel', 'fuel_type' => 'Fuel oil', 'scope' => 'Scope 1',
            'note' => 'Scope 1, stationary combustion.',
        ],
        'kerosene' => [
            'label' => 'Kerosene', 'slug' => 'fuel', 'fuel_type' => 'Burning oil', 'scope' => 'Scope 1',
            'note' => 'Scope 1, stationary combustion.',
        ],
        'water' => [
            'label' => 'Water supply', 'scope' => 'Scope 3',
            'note' => 'Scope 3, Category 1 (purchased goods and services). Also reported as water withdrawal under GRI 303.',
        ],
        'sewerage' => [
            'label' => 'Wastewater', 'scope' => 'Scope 3',
            'note' => 'Scope 3, Category 5 (waste generated in operations): wastewater treatment.',
        ],
        'other_fuel' => [
            'label' => 'Other fuel', 'scope' => 'Scope 1',
            'note' => 'Probably Scope 1, but the fuel was not recognised. Needs manual classification.',
        ],
        'other' => [
            'label' => 'Other', 'scope' => null,
            'note' => 'Not recognised as an emission source. Needs manual classification.',
        ],
    ];

    private const IMPERIAL_GALLON_LITRES = 4.54609;
    private const US_GALLON_LITRES = 3.785411784;

    public function __construct(
        private readonly EmissionCalculationService $calculator,
        private readonly GridRegionResolver $gridRegions,
    ) {
    }

    /**
     * @return array{lines: list<array>, totals: array, reporting_year: ?int, water_m3: ?float}
     */
    public function calculate(array $bill): array
    {
        $year = $this->reportingYear($bill);
        $emirate = ($bill['supplier_emirate'] ?? 'unknown') === 'unknown' ? null : $bill['supplier_emirate'];

        $lines = [];
        foreach (array_values($bill['lines'] ?? []) as $i => $line) {
            $lines[] = $this->calculateLine($i, $line, $emirate, $year);
        }

        $totals = ['Scope 1' => 0.0, 'Scope 2' => 0.0];
        $water = null;
        foreach ($lines as $line) {
            if ($line['co2e_kg'] !== null && isset($totals[$line['scope']])) {
                $totals[$line['scope']] += $line['co2e_kg'];
            }
            if ($line['category'] === 'water' && $line['water_m3'] !== null) {
                $water = ($water ?? 0) + $line['water_m3'];
            }
        }
        $totals['total_kg'] = $totals['Scope 1'] + $totals['Scope 2'];

        return [
            'lines' => $lines,
            'totals' => array_map(fn (float $kg) => round($kg, 3), $totals),
            'reporting_year' => $year,
            'water_m3' => $water === null ? null : round($water, 3),
        ];
    }

    private function calculateLine(int $index, array $line, ?string $emirate, ?int $year): array
    {
        $category = $line['category'] ?? 'other';
        $def = self::CATEGORIES[$category] ?? self::CATEGORIES['other'];
        $quantity = isset($line['quantity']) && is_numeric($line['quantity']) ? (float) $line['quantity'] : null;
        $unit = $line['unit'] ?? 'other';

        $result = [
            'index' => $index,
            'category' => $category,
            'label' => $def['label'],
            'description' => $line['description'] ?? '',
            'scope' => $def['scope'],
            'scope_note' => $def['note'],
            'quantity' => $quantity,
            'unit' => $unit,
            'calc_quantity' => null,
            'calc_unit' => null,
            'factor' => null,
            'co2e_kg' => null,
            'water_m3' => null,
            'status' => 'calculated',
            'notes' => [],
        ];

        if ($category === 'water' && $quantity !== null) {
            $m3 = $this->toCubicMetres($quantity, $unit);
            $result['water_m3'] = $m3 === null ? null : round($m3, 3);
        }

        if (empty($def['slug'])) {
            $result['status'] = $def['scope'] === 'Scope 3' ? 'scope3_not_calculated' : 'needs_review';

            return $result;
        }

        if ($quantity === null) {
            $result['status'] = 'no_quantity';
            $result['notes'][] = 'No consumption figure was read, so nothing can be calculated.';

            return $result;
        }

        $source = EmissionSourceMaster::where('quick_input_slug', $def['slug'])->where('is_active', true)->first();
        if (!$source) {
            return $this->noFactor($result, "Emission source \"{$def['slug']}\" is not set up.");
        }
        $result['scope'] = $source->scope;

        $fuelType = isset($def['fuel_type']) ? $this->fuelTypeFor($source->id, $def['fuel_type']) : null;
        if (isset($def['fuel_type']) && $fuelType === null) {
            return $this->noFactor($result, "No active factor for {$def['fuel_type']}.");
        }

        [$factorUnit, $calcQuantity, $conversionNote] = $this->matchUnit($source->id, $fuelType, $quantity, $unit);
        if ($factorUnit === null) {
            return $this->noFactor($result, "No {$def['label']} factor is published per {$unit}.");
        }

        $conditions = array_filter(['fuel_type' => $fuelType, 'unit' => $factorUnit], fn ($v) => $v !== null);
        $usesGridFactor = $def['slug'] === 'electricity' || CoolingUnit::isCooling($def['slug'], $fuelType);
        if ($usesGridFactor) {
            // Each emirate's grid has its own factor, published per year;
            // district cooling plants run on that grid.
            $conditions['region'] = $this->gridRegions->regionForEmirate($source->id, $emirate);
            if ($year !== null) {
                $conditions['reporting_year'] = $year;
            }
        }

        $factor = $this->calculator->selectEmissionFactor($source->id, $conditions);
        if (!$factor || $factor->unit !== $factorUnit || ($fuelType !== null && $factor->fuel_type !== $fuelType)) {
            return $this->noFactor($result, "No {$def['label']} factor matched.");
        }

        $co2e = $this->calculator->calculateCO2e($calcQuantity, $factor, $factor->unit);

        $result['calc_quantity'] = round($calcQuantity, 6);
        $result['calc_unit'] = $factor->unit;
        $result['co2e_kg'] = round((float) $co2e['co2e'], 3);
        $result['factor'] = [
            'id' => $factor->id,
            'value' => (float) ($factor->total_co2e_factor ?? $factor->factor_value),
            'unit' => $factor->unit,
            'region' => $factor->region,
            'year' => $factor->valid_from,
            'standard' => $factor->source_standard,
            'reference' => $factor->source_reference,
        ];
        if ($conversionNote) {
            $result['notes'][] = $conversionNote;
        }
        if ($usesGridFactor && $emirate !== null && $factor->region !== $emirate) {
            $kind = $def['slug'] === 'electricity' ? 'grid' : 'cooling';
            $result['notes'][] = "No {$emirate} {$kind} factor yet, so the UAE average was used.";
        }

        return $result;
    }

    private function noFactor(array $result, string $note): array
    {
        $result['status'] = 'no_factor';
        $result['notes'][] = $note;

        return $result;
    }

    /** The factor table's own spelling of a fuel, exact first. */
    private function fuelTypeFor(int $sourceId, string $name): ?string
    {
        $base = EmissionFactor::where('emission_source_id', $sourceId)->where('is_active', true);

        return (clone $base)->where('fuel_type', $name)->value('fuel_type')
            ?? (clone $base)->where('fuel_type', 'like', '%' . $name . '%')->orderBy('fuel_type')->value('fuel_type');
    }

    /**
     * Find a factor unit this quantity can be expressed in.
     *
     * @return array{0: ?string, 1: ?float, 2: ?string} factor unit, quantity in it, conversion note
     */
    private function matchUnit(int $sourceId, ?string $fuelType, float $quantity, string $unit): array
    {
        $factorUnits = EmissionFactor::where('emission_source_id', $sourceId)
            ->where('is_active', true)
            ->when($fuelType !== null, fn ($q) => $q->where('fuel_type', $fuelType))
            ->distinct()
            ->pluck('unit')
            ->filter()
            // Gas is billed on gross calorific value; prefer that kWh factor.
            ->sortBy(fn (string $u) => str_contains(strtolower($u), 'gross') ? 0 : 1)
            ->values();

        foreach ($this->equivalents($quantity, $unit) as [$key, $converted, $note]) {
            foreach ($factorUnits as $factorUnit) {
                if ($this->unitKey($factorUnit) === $key) {
                    return [$factorUnit, $converted, $note];
                }
            }
        }

        return [null, null, null];
    }

    /**
     * The quantity in every unit it converts to without a density, own unit first.
     *
     * @return list<array{0: string, 1: float, 2: ?string}>
     */
    private function equivalents(float $q, string $unit): array
    {
        return match ($unit) {
            'kWh' => [['kWh', $q, null]],
            'MWh' => [['kWh', $q * 1000, 'Converted MWh to kWh.']],
            'litres' => [['litres', $q, null], ['m3', $q / 1000, 'Converted litres to m³.']],
            'IG' => [
                ['litres', $q * self::IMPERIAL_GALLON_LITRES, 'Converted imperial gallons to litres.'],
                ['m3', $q * self::IMPERIAL_GALLON_LITRES / 1000, 'Converted imperial gallons to m³.'],
            ],
            'US_gallons' => [
                ['litres', $q * self::US_GALLON_LITRES, 'Converted US gallons to litres.'],
                ['m3', $q * self::US_GALLON_LITRES / 1000, 'Converted US gallons to m³.'],
            ],
            'm3' => [['m3', $q, null], ['litres', $q * 1000, 'Converted m³ to litres.']],
            'kg' => [['kg', $q, null], ['tonnes', $q / 1000, 'Converted kg to tonnes.']],
            'tonnes' => [['tonnes', $q, null], ['kg', $q * 1000, 'Converted tonnes to kg.']],
            'TRh' => [
                ['TRh', $q, null],
                ['kWh', $q * CoolingUnit::KWH_PER_TON_HOUR, 'Converted ton-hours to kWh of cooling delivered (1 TRh = 3.517 kWh).'],
            ],
            default => [],
        };
    }

    /** Which of our units a factor's free-text unit is, if any. */
    private function unitKey(string $factorUnit): ?string
    {
        $u = strtolower(trim($factorUnit));

        return match (true) {
            str_contains($u, 'kwh') => 'kWh',
            CoolingUnit::normalise($u) === CoolingUnit::TON_HOUR => 'TRh',
            str_contains($u, 'litre'), str_contains($u, 'liter'), $u === 'l' => 'litres',
            str_contains($u, 'cubic'), str_contains($u, 'm3'), str_contains($u, 'm³') => 'm3',
            str_contains($u, 'tonne'), $u === 't' => 'tonnes',
            $u === 'kg', str_contains($u, 'kilogram') => 'kg',
            default => null,
        };
    }

    private function toCubicMetres(float $q, string $unit): ?float
    {
        return match ($unit) {
            'm3' => $q,
            'litres' => $q / 1000,
            'IG' => $q * self::IMPERIAL_GALLON_LITRES / 1000,
            'US_gallons' => $q * self::US_GALLON_LITRES / 1000,
            default => null,
        };
    }

    /** The year the consumption belongs to: the period's end, else the issue date. */
    private function reportingYear(array $bill): ?int
    {
        foreach (['period_end', 'issue_date', 'period_start'] as $field) {
            if (!empty($bill[$field])) {
                try {
                    return Carbon::parse($bill[$field])->year;
                } catch (\Throwable) {
                    continue;
                }
            }
        }

        return null;
    }
}
