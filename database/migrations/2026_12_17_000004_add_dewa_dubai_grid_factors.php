<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Dubai grid electricity: replace the single 0.4041 row with DEWA's published
 * series, one row per year -- the Dubai counterpart of the EWEC migration.
 *
 * Source: DEWA Sustainability Report 2025, p.54, grid emission factor for
 * electricity, 2021-2025, published in tCO2e/MWh (= kg CO2e/kWh). DEWA also
 * prints a combined electricity-and-water intensity (0.4425 for 2025) on the
 * same page; that is not an electricity factor and is not loaded.
 *
 * Unlike EWEC's figures these are CO2e, so only total_co2e_factor is set: the
 * per-gas columns stay empty rather than pretending the whole value is CO2.
 *
 * The old row (10001) was labelled "DEWA Sustainability Report 2023" but its
 * 0.4041 matches none of the 2021-2025 values -- 2023 is 0.3979, which is the
 * figure the district-cooling path used to hard-code. It stays active because
 * existing entries reference it, but stops being the default, so
 * `emissions:recalculate` moves Dubai entries onto the year they belong to.
 *
 * emission_factors.id has no AUTO_INCREMENT in this schema, so ids are assigned
 * from the current maximum rather than hard-coded.
 */
return new class extends Migration
{
    private const REFERENCE_PREFIX = 'DEWA Sustainability Report 2025';
    private const REFERENCE = 'DEWA Sustainability Report 2025, p.54 (grid emission factor, electricity only, %d: %s tCO2e/MWh).';

    // Reporting year => kg CO2e per kWh.
    private const DEWA_FACTORS = [
        2021 => '0.4293',
        2022 => '0.4035',
        2023 => '0.3979',
        2024 => '0.4045',
        2025 => '0.3833',
    ];

    private const LEGACY_DUBAI_ID = 10001;

    public function up(): void
    {
        $legacy = DB::table('emission_factors')
            ->where('id', self::LEGACY_DUBAI_ID)
            ->where('region', 'Dubai')
            ->where('unit', 'kWh')
            ->first();

        // A database built from the schema alone has no factor data; nothing to do.
        if (!$legacy) {
            return;
        }

        $alreadyLoaded = DB::table('emission_factors')
            ->where('emission_source_id', $legacy->emission_source_id)
            ->where('region', 'Dubai')
            ->where('source_reference', 'like', self::REFERENCE_PREFIX . '%')
            ->exists();

        if ($alreadyLoaded) {
            return;
        }

        $now = now();

        DB::transaction(function () use ($legacy, $now) {
            $nextId = (int) DB::table('emission_factors')->lockForUpdate()->max('id') + 1;

            foreach (self::DEWA_FACTORS as $year => $kgPerKwh) {
                DB::table('emission_factors')->insert([
                    'id' => $nextId++,
                    'emission_source_id' => $legacy->emission_source_id,
                    'factor_value' => $kgPerKwh,
                    'total_co2e_factor' => $kgPerKwh,
                    'unit' => 'kWh',
                    'region' => 'Dubai',
                    'valid_from' => $year,
                    'valid_to' => $year,
                    'is_active' => true,
                    'is_default' => true,
                    'priority' => $legacy->priority ?? 0,
                    'source_standard' => 'UAE',
                    'source_reference' => sprintf(self::REFERENCE, $year, $kgPerKwh),
                    'gwp_version' => $legacy->gwp_version,
                    'calculation_method' => 'Location-based: kWh x DEWA grid emission factor',
                    'description' => "Dubai grid electricity (DEWA), {$year}",
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            DB::table('emission_factors')
                ->where('id', self::LEGACY_DUBAI_ID)
                ->update(['is_default' => false, 'updated_at' => $now]);
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            $dewaIds = DB::table('emission_factors')
                ->where('region', 'Dubai')
                ->where('source_reference', 'like', self::REFERENCE_PREFIX . '%')
                ->pluck('id');

            // Entries saved against a DEWA row would lose their factor, so
            // refuse rather than orphan them.
            if (DB::table('measurement_data')->whereIn('emission_factor_id', $dewaIds)->exists()) {
                throw new RuntimeException(
                    'Entries reference the DEWA Dubai factors. Recalculate them first (emissions:recalculate) or keep this migration.'
                );
            }

            DB::table('emission_factors')->whereIn('id', $dewaIds)->delete();

            DB::table('emission_factors')
                ->where('id', self::LEGACY_DUBAI_ID)
                ->update(['is_default' => true]);
        });
    }
};
