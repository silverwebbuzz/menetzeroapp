<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Abu Dhabi grid electricity: replace the 2019 EAD inventory figure (0.41) with
 * EWEC's published actuals, one row per year.
 *
 * Source: EWEC Statistical Report 2025, p.40, "CO2 Intensities (Power and
 * Water) and Total Emissions 2021-2035" -- the 2021-2025 columns are marked
 * actuals, 2026 onwards forecasts. Forecasts are deliberately not loaded: a
 * forecast is not a factor anyone can audit against.
 *
 * Two things a reviewer will ask about:
 *
 *   - EWEC publishes CO2 intensity, not CO2e. CH4 and N2O from gas-fired
 *     generation add well under 1%, so the number is used as-is, but the rows
 *     carry co2_factor and say "CO2 only" so a report never calls it CO2e
 *     without qualification.
 *   - EWEC's plants co-generate power and desalinated water and split the
 *     emissions between them. 2025 power intensity fell (243 -> 187 g/kWh)
 *     while water intensity rose (6.4 -> 10.6 kg/m3) and total CO2 rose, so
 *     part of the 2025 drop is allocation, not a cleaner grid. It is still the
 *     official figure.
 *
 * Every EWEC row is is_default so the selector can pick the edition matching
 * the entry's reporting year (see EmissionCalculationService::pickBestFactor).
 * The 2019 row stays active -- existing entries reference it -- but stops being
 * the default.
 *
 * emission_factors.id has no AUTO_INCREMENT in this schema, so ids are assigned
 * from the current maximum rather than hard-coded.
 */
return new class extends Migration
{
    private const REFERENCE = 'EWEC Statistical Report 2025, p.40 (CO2 intensity of power, %d actual: %s kg CO2/kWh). CO2 only.';

    // Reporting year => kg CO2 per kWh.
    private const EWEC_ACTUALS = [
        2021 => '0.231',
        2022 => '0.251',
        2023 => '0.227',
        2024 => '0.243',
        2025 => '0.187',
    ];

    // The 2019 EAD inventory row these replace as the Abu Dhabi default.
    private const LEGACY_ABU_DHABI_ID = 10002;

    public function up(): void
    {
        $legacy = DB::table('emission_factors')
            ->where('id', self::LEGACY_ABU_DHABI_ID)
            ->where('region', 'Abu Dhabi')
            ->where('unit', 'kWh')
            ->first();

        // A database built from the schema alone has no factor data; nothing to do.
        if (!$legacy) {
            return;
        }

        // Re-running must not duplicate the series.
        $alreadyLoaded = DB::table('emission_factors')
            ->where('emission_source_id', $legacy->emission_source_id)
            ->where('region', 'Abu Dhabi')
            ->where('source_reference', 'like', 'EWEC Statistical Report 2025%')
            ->exists();

        if ($alreadyLoaded) {
            return;
        }

        $now = now();

        DB::transaction(function () use ($legacy, $now) {
            $nextId = (int) DB::table('emission_factors')->lockForUpdate()->max('id') + 1;

            foreach (self::EWEC_ACTUALS as $year => $kgPerKwh) {
                DB::table('emission_factors')->insert([
                    'id' => $nextId++,
                    'emission_source_id' => $legacy->emission_source_id,
                    'factor_value' => $kgPerKwh,
                    'total_co2e_factor' => $kgPerKwh,
                    'co2_factor' => $kgPerKwh,
                    'unit' => 'kWh',
                    'region' => 'Abu Dhabi',
                    'valid_from' => $year,
                    'valid_to' => $year,
                    'is_active' => true,
                    'is_default' => true,
                    'priority' => $legacy->priority ?? 0,
                    'source_standard' => 'UAE',
                    'source_reference' => sprintf(self::REFERENCE, $year, $kgPerKwh),
                    'gwp_version' => $legacy->gwp_version,
                    'calculation_method' => 'Location-based: kWh x EWEC grid CO2 intensity',
                    'description' => "Abu Dhabi grid electricity (EWEC), {$year}",
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            DB::table('emission_factors')
                ->where('id', self::LEGACY_ABU_DHABI_ID)
                ->update(['is_default' => false, 'updated_at' => $now]);
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            // Entries saved against an EWEC row would lose their factor, so
            // refuse rather than orphan them.
            $ewecIds = DB::table('emission_factors')
                ->where('region', 'Abu Dhabi')
                ->where('source_reference', 'like', 'EWEC Statistical Report 2025%')
                ->pluck('id');

            if (DB::table('measurement_data')->whereIn('emission_factor_id', $ewecIds)->exists()) {
                throw new RuntimeException(
                    'Entries reference the EWEC Abu Dhabi factors. Recalculate them first (emissions:recalculate) or keep this migration.'
                );
            }

            DB::table('emission_factors')->whereIn('id', $ewecIds)->delete();

            DB::table('emission_factors')
                ->where('id', self::LEGACY_ABU_DHABI_ID)
                ->update(['is_default' => true]);
        });
    }
};
