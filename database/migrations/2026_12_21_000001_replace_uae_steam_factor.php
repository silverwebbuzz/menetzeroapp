<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Purchased steam: replace 0.4041 per kWh, which is an old DEWA electricity
 * factor, with one for steam.
 *
 * Steam is raised in fuel-fired boilers, so the grid factor says nothing about
 * it. US EPA publishes a purchased steam and heat factor on exactly the basis
 * that applies when the supplier gives no factor of its own: natural gas at 80%
 * thermal efficiency. Per mmBtu: 66.33 kg CO2, 1.25 g CH4, 0.125 g N2O.
 * With AR5 GWPs (28, 265) and 293.07107 kWh per mmBtu that is 0.22656 kg CO2e
 * per kWh of steam. The UK factor (0.17529) was not used: it averages the UK's
 * combined heat and power plants.
 *
 * Row 10012 is deactivated, not deleted: saved entries still point at it, and
 * this migration changes no entry. `emissions:recalculate` shows the effect.
 *
 * emission_factors.id has no AUTO_INCREMENT in this schema, so the id is
 * assigned from the current maximum rather than hard-coded.
 */
return new class extends Migration
{
    private const REFERENCE = 'US EPA GHG Emission Factors Hub 2025, Table 7 Steam and Heat (natural gas, 80% thermal efficiency): 66.33 kg CO2, 1.25 g CH4, 0.125 g N2O per mmBtu.';
    private const LEGACY_STEAM_ID = 10012;

    public function up(): void
    {
        $legacy = DB::table('emission_factors')
            ->where('id', self::LEGACY_STEAM_ID)
            ->where('fuel_type', 'Steam')
            ->where('unit', 'kWh')
            ->first();

        // A database built from the schema alone has no factor data; nothing to do.
        if (!$legacy || $this->newRow()->exists()) {
            return;
        }

        DB::transaction(function () use ($legacy) {
            DB::table('emission_factors')->insert([
                'id' => (int) DB::table('emission_factors')->lockForUpdate()->max('id') + 1,
                'emission_source_id' => $legacy->emission_source_id,
                'factor_value' => '0.226560',
                'total_co2e_factor' => '0.226560',
                'co2_factor' => '0.226327',
                // As CO2e, like the DESNZ rows.
                'ch4_factor' => '0.000119',
                'n2o_factor' => '0.000113',
                'unit' => 'kWh',
                'fuel_type' => 'Steam',
                'region' => 'UAE',
                'valid_from' => 2025,
                'is_active' => true,
                'is_default' => true,
                'priority' => $legacy->priority ?? 0,
                'source_standard' => 'USEPA',
                'source_reference' => self::REFERENCE,
                'gwp_version' => 'AR5',
                'calculation_method' => 'Location-based: kWh of steam x natural gas boiler factor (80% efficiency)',
                'description' => 'Purchased steam, per kWh delivered',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('emission_factors')->where('id', self::LEGACY_STEAM_ID)
                ->update(['is_active' => false, 'updated_at' => now()]);
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            $id = $this->newRow()->value('id');
            if (!$id) {
                return;
            }

            // Entries saved against this row would lose their factor.
            if (DB::table('measurement_data')->where('emission_factor_id', $id)->exists()) {
                throw new RuntimeException('Entries reference the EPA steam factor, so it cannot be removed.');
            }

            DB::table('emission_factors')->where('id', $id)->delete();
            DB::table('emission_factors')->where('id', self::LEGACY_STEAM_ID)->update(['is_active' => true]);
        });
    }

    private function newRow()
    {
        return DB::table('emission_factors')
            ->where('fuel_type', 'Steam')
            ->where('source_reference', self::REFERENCE);
    }
};
