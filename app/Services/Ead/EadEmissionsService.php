<?php

namespace App\Services\Ead;

use App\Models\Location;
use App\Models\MeasurementData;
use App\Services\GhgReportService;
use App\Support\Ead\EadReference;
use Carbon\CarbonImmutable;

/**
 * One facility's emissions as EAD counts them, read from the same
 * measurement_data as every other report.
 *
 * EAD's basis differs from the GHG inventory in four ways, each handled here:
 *  - Scope 1 only (TG FAQ Q7): electricity and Scope 3 are left out.
 *  - CO2 and CH4 only: N2O and refrigerant HFCs are counted as excluded, so
 *    the figure can be reconciled with the inventory.
 *  - CH4 at AR5 GWP (template sheet 3g), restated from whatever GWP the
 *    stored factor used.
 *  - Calendar year (TG s.4 "Reporting Period"): measurements are picked by
 *    their period dates, and one that straddles 1 January is prorated by days,
 *    because a company's fiscal year need not start in January.
 *
 * Entries whose factor has no per-gas split are counted wholly as CO2. That
 * slightly overstates (their N2O is included), which is the safe side for a
 * threshold test, and the amount is reported so it is not hidden.
 */
class EadEmissionsService
{
    /**
     * Each Scope 1 entry that falls in the calendar year, with its share of the
     * year and its kg split the way EAD counts it. The evidence list and pack
     * read this too, so they always cover exactly the entries in the figure.
     *
     * @return list<array{row: MeasurementData, share: float, co2_kg: float, ch4_kg: float, n2o_kg: float, refrigerant_kg: float, unsplit_kg: float}>
     */
    public function countedEntries(Location $location, int $year): array
    {
        $yearStart = CarbonImmutable::create($year, 1, 1);
        $yearEnd = CarbonImmutable::create($year, 12, 31);

        $rows = MeasurementData::with([
            'emissionSource:id,name',
            'emissionFactor:id,unit,factor_value,source_standard,source_reference,gwp_version',
            'measurement:id,location_id,period_start,period_end',
        ])
            ->where('scope', 'Scope 1')
            ->where('calculated_co2e', '>', 0)
            // A year either side: an invoice saved into a neighbouring fiscal
            // year can still fall in this one. shareInYear() decides.
            ->whereHas('measurement', fn ($q) => $q->where('location_id', $location->id)
                ->whereDate('period_start', '<=', $yearEnd->addYear()->toDateString())
                ->whereDate('period_end', '>=', $yearStart->subYear()->toDateString()))
            ->orderBy('entry_date')
            ->orderBy('id')
            ->get();

        $entries = [];
        foreach ($rows as $row) {
            $share = $this->shareInYear($row, $yearStart, $yearEnd);
            if ($share <= 0) {
                continue;
            }

            [$co2, $ch4, $n2o, $refrigerant, $unsplit] = $this->splitForEad($row, (float) $row->calculated_co2e * $share);
            $entries[] = [
                'row' => $row, 'share' => $share,
                'co2_kg' => $co2, 'ch4_kg' => $ch4, 'n2o_kg' => $n2o, 'refrigerant_kg' => $refrigerant, 'unsplit_kg' => $unsplit,
            ];
        }

        return $entries;
    }

    /**
     * [source name, fuel, unit]: what makes an entry part of one source stream.
     * The full MRV keys its per-stream settings on these, so they must stay
     * the same as the grouping in forLocation().
     */
    public static function streamParts(MeasurementData $row): array
    {
        $source = $row->emissionSource->name ?? 'Unnamed source';
        $fuel = trim((string) $row->fuel_type) ?: ($row->emissionSource->name ?? 'Fuel');
        $unit = trim((string) $row->unit) ?: (string) ($row->emissionFactor->unit ?? '');

        return [$source, $fuel, $unit];
    }

    public function forLocation(Location $location, int $year): array
    {
        $entries = $this->countedEntries($location, $year);

        $co2Kg = 0.0;
        $ch4Kg = 0.0;
        $refrigerantKg = 0.0;
        $n2oKg = 0.0;
        $unsplitKg = 0.0;
        $prorated = false;
        $sources = [];
        $references = [];

        foreach ($entries as $entry) {
            $row = $entry['row'];
            $share = $entry['share'];
            $prorated = $prorated || $share < 1;
            [$co2, $ch4, $n2o, $refrigerant, $unsplit] = [$entry['co2_kg'], $entry['ch4_kg'], $entry['n2o_kg'], $entry['refrigerant_kg'], $entry['unsplit_kg']];

            $refrigerantKg += $refrigerant;
            $n2oKg += $n2o;
            $unsplitKg += $unsplit;
            if ($co2 + $ch4 <= 0) {
                continue;
            }

            $co2Kg += $co2;
            $ch4Kg += $ch4;

            $sourceId = (int) $row->emission_source_id;
            $sources[$sourceId] ??= [
                'name' => $row->emissionSource->name ?? 'Unnamed source',
                'co2_kg' => 0.0, 'ch4_kg' => 0.0, 'entry_count' => 0, 'streams' => [],
            ];
            $sources[$sourceId]['co2_kg'] += $co2;
            $sources[$sourceId]['ch4_kg'] += $ch4;
            $sources[$sourceId]['entry_count']++;

            [, $fuel, $unit] = self::streamParts($row);
            $streamKey = strtolower($fuel . '|' . $unit);
            $sources[$sourceId]['streams'][$streamKey] ??= [
                'fuel' => $fuel, 'unit' => $unit, 'quantity' => 0.0, 'has_quantity' => false, 'kg' => 0.0,
            ];
            $stream = &$sources[$sourceId]['streams'][$streamKey];
            if ($row->quantity !== null) {
                $stream['quantity'] += (float) $row->quantity * $share;
                $stream['has_quantity'] = true;
            }
            $stream['kg'] += $co2 + $ch4;
            unset($stream);

            $references[] = $this->referenceOf($row);
        }

        $totalKg = $co2Kg + $ch4Kg;
        $totalTonnes = GhgReportService::kgToTonnes($totalKg);

        return [
            'year' => $year,
            'entry_count' => count($entries),
            'has_data' => $totalKg > 0,
            'co2_tonnes' => GhgReportService::kgToTonnes($co2Kg),
            'ch4_tonnes' => GhgReportService::kgToTonnes($ch4Kg),
            'total_tonnes' => $totalTonnes,
            'threshold_percent' => round($totalTonnes / EadReference::THRESHOLD_TONNES * 100, 1),
            'status' => $this->status($totalKg, $totalTonnes),
            'sources' => $this->finishSources($sources),
            'excluded' => [
                'refrigerant_tonnes' => GhgReportService::kgToTonnes($refrigerantKg),
                'n2o_tonnes' => GhgReportService::kgToTonnes($n2oKg),
            ],
            'unsplit_tonnes' => GhgReportService::kgToTonnes($unsplitKg),
            'prorated' => $prorated,
            'factor_references' => array_values(array_unique(array_filter($references))),
        ];
    }

    /** below | near | above | no_data */
    private function status(float $totalKg, float $totalTonnes): string
    {
        return match (true) {
            $totalKg <= 0 => 'no_data',
            $totalTonnes >= EadReference::THRESHOLD_TONNES => 'above',
            $totalTonnes >= EadReference::NEAR_THRESHOLD_TONNES => 'near',
            default => 'below',
        };
    }

    /** The dates the entry covers: the invoice's own period when it came from a bill, else its measurement's. */
    public function periodOf(MeasurementData $row): ?array
    {
        $extra = is_array($row->additional_data) ? $row->additional_data : [];
        foreach ([[$extra['period_start'] ?? null, $extra['period_end'] ?? null], [$row->measurement?->period_start, $row->measurement?->period_end]] as [$start, $end]) {
            if (!$start || !$end) {
                continue;
            }
            try {
                $start = CarbonImmutable::parse($start)->startOfDay();
                $end = CarbonImmutable::parse($end)->startOfDay();
            } catch (\Throwable) {
                continue;
            }
            if ($end->greaterThanOrEqualTo($start)) {
                return [$start, $end];
            }
        }

        return null;
    }

    /**
     * Fraction of the entry's period that falls inside the year. A fuel invoice
     * prints its own period, which places it more exactly than the fiscal-year
     * measurement it was saved into.
     */
    private function shareInYear(MeasurementData $row, CarbonImmutable $yearStart, CarbonImmutable $yearEnd): float
    {
        $period = $this->periodOf($row);
        if (!$period) {
            return 1.0;
        }

        [$start, $end] = $period;
        $periodDays = (int) round(abs($start->diffInDays($end))) + 1;
        if ($periodDays <= 0) {
            return 1.0;
        }

        $from = $start->max($yearStart);
        $to = $end->min($yearEnd);
        if ($from->greaterThan($to)) {
            return 0.0;
        }

        return min(1.0, ((int) round(abs($from->diffInDays($to))) + 1) / $periodDays);
    }

    /**
     * kg CO2e as [co2, ch4 at AR5, n2o excluded, refrigerant excluded, counted unsplit].
     * The per-gas columns hold CO2e per gas and are trusted only when they add
     * up to the entry, the same rule the ISO 14064 report uses.
     */
    private function splitForEad(MeasurementData $row, float $kg): array
    {
        $gasType = strtoupper(trim((string) $row->gas_type));
        if ($gasType !== '') {
            // R-744 is CO2 itself; every other refrigerant is an F-gas EAD does not cover.
            return ($gasType === 'CO2' || str_contains($gasType, '744'))
                ? [$kg, 0.0, 0.0, 0.0, 0.0]
                : [0.0, 0.0, 0.0, $kg, 0.0];
        }

        $total = (float) $row->calculated_co2e;
        $co2 = (float) $row->co2_emissions;
        $ch4 = (float) $row->ch4_emissions;
        $n2o = (float) $row->n2o_emissions;
        $sum = $co2 + $ch4 + $n2o;

        if ($sum > 0 && abs($sum - $total) <= max(0.01 * $total, 0.000001)) {
            $scale = $kg / $sum;
            $usedGwp = EadReference::CH4_GWP_BY_VERSION[strtoupper((string) ($row->emissionFactor->gwp_version ?? ''))]
                ?? EadReference::CH4_GWP_AR5;

            return [
                $co2 * $scale,
                $ch4 * $scale * EadReference::CH4_GWP_AR5 / $usedGwp,
                $n2o * $scale,
                0.0,
                0.0,
            ];
        }

        return [$kg, 0.0, 0.0, 0.0, $kg];
    }

    public function referenceOf(MeasurementData $row): ?string
    {
        if ((float) $row->supplier_emission_factor > 0) {
            return 'Supplier-specific factor entered by the operator';
        }

        $factor = $row->emissionFactor;
        if (!$factor) {
            return null;
        }

        return trim(($factor->source_standard ?? '') . ' – ' . ($factor->source_reference ?? ''), ' –');
    }

    private function finishSources(array $sources): array
    {
        $finished = [];
        foreach ($sources as $source) {
            $streams = [];
            foreach ($source['streams'] as $stream) {
                $streams[] = [
                    'fuel' => $stream['fuel'],
                    'unit' => $stream['unit'],
                    'quantity' => $stream['has_quantity'] ? round($stream['quantity'], 4) : null,
                    'tonnes' => GhgReportService::kgToTonnes($stream['kg']),
                ];
            }
            usort($streams, fn ($a, $b) => $b['tonnes'] <=> $a['tonnes']);

            $finished[] = [
                'name' => $source['name'],
                'co2_tonnes' => GhgReportService::kgToTonnes($source['co2_kg']),
                'ch4_tonnes' => GhgReportService::kgToTonnes($source['ch4_kg']),
                'total_tonnes' => GhgReportService::kgToTonnes($source['co2_kg'] + $source['ch4_kg']),
                'entry_count' => $source['entry_count'],
                'streams' => $streams,
            ];
        }
        usort($finished, fn ($a, $b) => $b['total_tonnes'] <=> $a['total_tonnes']);

        return $finished;
    }
}
