<?php

namespace App\Console\Commands;

use App\Models\EmissionFactor;
use App\Models\MeasurementData;
use App\Services\EmissionCalculationService;
use App\Services\GridRegionResolver;
use App\Services\MeasurementService;
use App\Support\CoolingUnit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Bring saved entries in line with the current emission factors.
 *
 * An entry stores its calculated CO2e when it is saved. Correcting a factor
 * (the 2026 DESNZ update, the EWEC Abu Dhabi series) changes nothing already
 * saved, so reports keep showing the old numbers until the entry is edited.
 *
 * What is recalculated:
 *   - grid electricity (location-based): the factor is chosen again, because
 *     emirate and reporting year were not taken into account when it was saved;
 *   - district cooling, likewise: its factor follows the emirate's grid, and
 *     the flat ones used before December 2026 were wrong;
 *   - purchased steam, which used an electricity factor until then;
 *   - everything else: the same factor row, which carries corrected values.
 *
 * What is never touched: entries with a user-supplied factor (market-based
 * supplier factors, custom heat/steam/cooling), because that number is the
 * user's, not ours; and orphaned entries whose measurement or location has
 * been deleted, which no report reads.
 *
 * Dry run by default. Totals may already have been reported to a regulator, so
 * --apply is a deliberate, per-company decision.
 */
class RecalculateEmissionsCommand extends Command
{
    protected $signature = 'emissions:recalculate
                            {--company=* : Only these company ids}
                            {--year= : Only this reporting year}
                            {--apply : Write the new values (default is a dry run)}
                            {--details : List every changed entry}';

    protected $description = 'Recalculate saved entries against the current emission factors (dry run unless --apply)';

    // Below this, a difference is rounding, not a change.
    /** Matches the decimal:4 cast on MeasurementData::calculated_co2e. */
    private const STORED_DECIMALS = 4;

    public function handle(
        EmissionCalculationService $calculator,
        GridRegionResolver $gridRegions,
        MeasurementService $measurements,
    ): int {
        $apply = (bool) $this->option('apply');
        $companyIds = array_filter(array_map('intval', (array) $this->option('company')));

        $query = MeasurementData::query()
            ->with(['measurement.location.company', 'emissionSource'])
            ->whereNotNull('emission_factor_id')
            ->orderBy('id');

        if ($companyIds) {
            $query->whereHas('measurement.location', fn ($q) => $q->whereIn('company_id', $companyIds));
        }
        if ($this->option('year')) {
            $query->whereHas('measurement', fn ($q) => $q->where('fiscal_year', (int) $this->option('year')));
        }

        $changes = [];
        $skipped = ['orphaned' => 0, 'user factor' => 0, 'factor missing' => 0, 'error' => 0];
        $errors = [];

        foreach ($query->cursor() as $entry) {
            if (!$entry->measurement?->location) {
                $skipped['orphaned']++;
                continue;
            }

            if ($entry->supplier_emission_factor !== null) {
                $skipped['user factor']++;
                continue;
            }

            $factor = $this->factorFor($entry, $calculator, $gridRegions);
            if (!$factor) {
                $skipped['factor missing']++;
                continue;
            }

            try {
                $unit = $this->isCooling($entry) ? CoolingUnit::normalise($entry->unit) : $entry->unit;
                $result = $calculator->calculateCO2e((float) $entry->quantity, $factor, $unit);
            } catch (\Throwable $e) {
                // Grouped, not one line per entry: a bad unit conversion
                // repeats across hundreds of rows and buries the summary.
                $skipped['error']++;
                $errors[$e->getMessage()][] = $entry->id;
                continue;
            }

            // MeasurementData casts calculated_co2e to decimal:4, so a value is
            // saved at 4 places whatever the calculator returns. Comparing at
            // the calculator's 6 places reported those entries as changed on
            // every run, forever.
            $old = round((float) $entry->calculated_co2e, self::STORED_DECIMALS);
            $new = round((float) $result['co2e'], self::STORED_DECIMALS);
            if ($new === $old && (int) $factor->id === (int) $entry->emission_factor_id) {
                continue;
            }

            $changes[] = [$entry, $factor, $result, $old, $new];
        }

        $this->report($changes, $skipped, $errors);

        if (!$changes) {
            return self::SUCCESS;
        }

        if (!$apply) {
            $this->newLine();
            $this->info('Dry run: nothing was written. Re-run with --apply (and --company=ID) to save these values.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($changes, $measurements) {
            $touched = [];

            foreach ($changes as [$entry, $factor, $result]) {
                $entry->update([
                    'calculated_co2e' => $result['co2e'],
                    'co2_emissions' => $result['co2'],
                    'ch4_emissions' => $result['ch4'],
                    'n2o_emissions' => $result['n2o'],
                    'emission_factor_id' => $factor->id,
                    'gwp_version_used' => $factor->gwp_version ?? $entry->gwp_version_used,
                    'calculation_method' => $factor->calculation_method ?? $entry->calculation_method,
                ]);
                $touched[$entry->measurement_id] = true;
            }

            foreach (array_keys($touched) as $measurementId) {
                $measurements->updateMeasurementTotals($measurementId);
            }
        });

        $this->info('Saved '.count($changes).' entries and refreshed their measurement totals.');

        return self::SUCCESS;
    }

    private function isCooling(MeasurementData $entry): bool
    {
        return CoolingUnit::isCooling($entry->emissionSource?->quick_input_slug, $this->energyType($entry));
    }

    private function isSteam(MeasurementData $entry): bool
    {
        return $entry->emissionSource?->quick_input_slug === 'heat-steam-cooling'
            && strcasecmp((string) $this->energyType($entry), 'Steam') === 0;
    }

    private function energyType(MeasurementData $entry): ?string
    {
        // Entries saved before fuel_type was filled still have their factor's.
        return $entry->fuel_type ?: EmissionFactor::whereKey($entry->emission_factor_id)->value('fuel_type');
    }

    private function factorFor(MeasurementData $entry, EmissionCalculationService $calculator, GridRegionResolver $gridRegions): ?EmissionFactor
    {
        $source = $entry->emissionSource;
        $isLocationBasedGrid = $source
            && $source->quick_input_slug === 'electricity'
            && $entry->scope2_method !== 'market';
        $isCooling = $this->isCooling($entry);

        if ($isLocationBasedGrid || $isCooling) {
            $region = $gridRegions->regionFor($source->id, $entry->measurement->location);

            // Location says nothing about the emirate, but the entry was saved
            // against one (bulk import lets the user name it): keep that
            // emirate rather than fall back to the national average.
            $savedRegion = EmissionFactor::whereKey($entry->emission_factor_id)->value('region');
            if ($region === GridRegionResolver::NATIONAL && $savedRegion
                && !in_array($savedRegion, [GridRegionResolver::NATIONAL, 'Global'], true)) {
                $region = $savedRegion;
            }

            return $calculator->selectEmissionFactor($source->id, [
                'region' => $region,
                'fuel_type' => $isCooling ? 'Cooling' : null,
                'unit' => $isCooling ? CoolingUnit::normalise($entry->unit) : $entry->unit,
                'reporting_year' => $entry->measurement?->fiscal_year,
            ]);
        }

        if ($this->isSteam($entry)) {
            return $calculator->selectEmissionFactor($source->id, [
                'region' => GridRegionResolver::NATIONAL,
                'fuel_type' => 'Steam',
                'unit' => $entry->unit,
            ]);
        }

        return EmissionFactor::where('id', $entry->emission_factor_id)->where('is_active', true)->first();
    }

    private function report(array $changes, array $skipped, array $errors): void
    {
        $byCompany = [];
        foreach ($changes as [$entry, , , $old, $new]) {
            $company = $entry->measurement?->location?->company;
            $key = $company?->id ?? 0;
            $byCompany[$key] ??= [$key, $company?->name ?? '(no company)', 0, 0.0, 0.0];
            $byCompany[$key][2]++;
            $byCompany[$key][3] += $old;
            $byCompany[$key][4] += $new;
        }

        if (!$byCompany) {
            $this->info('Every saved entry already matches the current factors.');
        } else {
            $this->table(
                ['Company id', 'Company', 'Entries changing', 'Old t CO2e', 'New t CO2e', 'Change'],
                array_map(fn ($r) => [
                    $r[0], $r[1], $r[2],
                    number_format($r[3] / 1000, 3), number_format($r[4] / 1000, 3),
                    $r[3] > 0 ? sprintf('%+.1f%%', ($r[4] - $r[3]) / $r[3] * 100) : 'n/a',
                ], array_values($byCompany))
            );
        }

        if ($this->option('details') && $changes) {
            $this->table(
                ['Entry', 'Company', 'Year', 'Source', 'Quantity', 'Old factor', 'New factor', 'Old kg', 'New kg'],
                array_map(fn ($c) => [
                    $c[0]->id,
                    $c[0]->measurement?->location?->company?->name,
                    $c[0]->measurement?->fiscal_year,
                    $c[0]->emissionSource?->name,
                    $c[0]->quantity.' '.$c[0]->unit,
                    $c[0]->emission_factor_id,
                    $c[1]->id.' ('.($c[1]->region ?? '').' '.($c[1]->valid_from ?? '').')',
                    number_format($c[3], 3),
                    number_format($c[4], 3),
                ], $changes)
            );
        }

        $this->line(sprintf(
            'Skipped: %d orphaned (measurement or location deleted), %d with a user-supplied factor, %d whose factor is missing or inactive, %d errors.',
            $skipped['orphaned'], $skipped['user factor'], $skipped['factor missing'], $skipped['error']
        ));

        foreach ($errors as $message => $ids) {
            $this->warn(sprintf('%d entries: %s', count($ids), $message));
            $this->line('  Entry ids: '.implode(', ', array_slice($ids, 0, 20)).(count($ids) > 20 ? ', ...' : ''));
        }
    }
}
