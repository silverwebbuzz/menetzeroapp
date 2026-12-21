<?php

namespace Tests\Feature;

use App\Http\Controllers\QuickInputController;
use App\Models\Company;
use App\Models\EmissionFactor;
use App\Models\EmissionSourceMaster;
use App\Models\MeasurementData;
use App\Models\User;
use App\Services\Bills\BillEmissionCalculator;
use App\Services\Scope12BulkImportService;
use App\Support\CoolingUnit;
use App\Support\JsonField;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/**
 * District cooling by emirate and year, against a copy of the live cooling rows
 * (read from production in December 2026).
 */
class DistrictCoolingFactorTest extends TestCase
{
    private const ELECTRICITY = 57;
    private const COOLING = 58;
    private const MIGRATION = 'database/migrations/2026_12_21_000000_add_district_cooling_factors_by_emirate.php';

    protected function setUp(): void
    {
        parent::setUp();

        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        DB::table('emission_sources_master')->insert([
            ['id' => self::ELECTRICITY, 'name' => 'Electricity', 'description' => 'x', 'scope' => 'Scope 2', 'quick_input_slug' => 'electricity', 'is_quick_input' => 1, 'emission_type' => 'electricity'],
            ['id' => self::COOLING, 'name' => 'Heat, Steam & Cooling', 'description' => 'x', 'scope' => 'Scope 2', 'quick_input_slug' => 'heat-steam-cooling', 'is_quick_input' => 1, 'emission_type' => 'electricity'],
        ]);

        $live = [
            [149, 'Heat', '0.226543', 'kWh', 'Global', 0],
            [151, 'Cooling', '0.226543', 'kWh', 'Global', 0],
            [10010, 'Cooling', '0.432000', 'RT', 'UAE', 1],
            [10011, 'Cooling', '0.549000', 'kWh', 'UAE', 0],
            [10012, 'Steam', '0.404100', 'kWh', 'UAE', 1],
        ];
        foreach ($live as [$id, $type, $value, $unit, $region, $default]) {
            DB::table('emission_factors')->insert([
                'id' => $id, 'emission_source_id' => self::COOLING, 'fuel_type' => $type, 'factor_value' => $value, 'unit' => $unit,
                'region' => $region, 'valid_from' => 2020, 'is_active' => 1, 'is_default' => $default,
                'source_standard' => 'UAE', 'source_reference' => 'Emirates Nature-WWF GHG Guide 2020 / Tabreed',
            ]);
        }

        // The two grid series the cooling rows are derived from.
        foreach ([[10001, 'Dubai', '0.404100'], [10002, 'Abu Dhabi', '0.410000']] as [$id, $region, $value]) {
            DB::table('emission_factors')->insert([
                'id' => $id, 'emission_source_id' => self::ELECTRICITY, 'factor_value' => $value, 'unit' => 'kWh',
                'region' => $region, 'valid_from' => 2019, 'is_active' => 1, 'is_default' => 1, 'source_standard' => 'UAE',
            ]);
        }
        foreach (['2026_12_17_000000_add_ewec_abu_dhabi_grid_factors', '2026_12_17_000004_add_dewa_dubai_grid_factors'] as $grid) {
            (require base_path("database/migrations/{$grid}.php"))->up();
        }

        DB::table('emission_source_form_fields')->insert([
            'id' => 9001, 'emission_source_id' => self::COOLING, 'field_name' => 'unit_of_measure', 'field_type' => 'select',
            'field_label' => 'Unit', 'field_options' => json_encode(['kWh', 'RT']),
        ]);

        DB::table('companies')->insert(['id' => 1, 'name' => 'Co', 'slug' => 'co', 'email' => 'co@example.test', 'emirate' => 'Dubai']);
        DB::table('locations')->insert([
            ['id' => 11, 'company_id' => 1, 'name' => 'Dubai HQ', 'city' => 'Dubai', 'is_active' => 1],
            ['id' => 12, 'company_id' => 1, 'name' => 'Abu Dhabi office', 'city' => 'Abu Dhabi', 'is_active' => 1],
            ['id' => 13, 'company_id' => 1, 'name' => 'Sharjah store', 'city' => 'Sharjah', 'is_active' => 1],
        ]);

        $this->runMigration('up');
    }

    private function runMigration(string $direction): void
    {
        (require base_path(self::MIGRATION))->{$direction}();
    }

    private function bill(float $quantity, string $unit, string $emirate, string $end = '2025-06-30'): array
    {
        return app(BillEmissionCalculator::class)->calculate([
            'supplier_emirate' => $emirate, 'period_end' => $end,
            'lines' => [['category' => 'district_cooling', 'quantity' => $quantity, 'unit' => $unit]],
        ])['lines'][0];
    }

    private function entry(int $id, int $locationId, int $factorId, float $qty, string $unit, float $co2e, ?float $supplier = null, ?string $fuelType = 'Cooling'): void
    {
        DB::table('measurements')->insertOrIgnore([
            'id' => $locationId, 'location_id' => $locationId, 'period_start' => '2025-01-01', 'period_end' => '2025-12-31',
            'frequency' => 'annually', 'fiscal_year' => 2025, 'fiscal_year_start_month' => 'January', 'created_by' => 1,
        ]);
        DB::table('measurement_data')->insert([
            'id' => $id, 'measurement_id' => $locationId, 'emission_source_id' => self::COOLING, 'field_name' => 'quick_input',
            'quantity' => $qty, 'unit' => $unit, 'calculated_co2e' => $co2e, 'emission_factor_id' => $factorId, 'fuel_type' => $fuelType,
            'scope' => 'Scope 2', 'scope2_method' => 'location', 'supplier_emission_factor' => $supplier,
        ]);
    }

    private function actAsOwner(): void
    {
        $user = new class extends User {
            public function getActiveCompany()
            {
                return Company::find(1);
            }
        };
        $user->id = 999;
        $this->actingAs($user);
    }

    private function preview(array $input): array
    {
        $this->actAsOwner();
        $response = app(QuickInputController::class)->calculate(new Request($input + [
            'emission_source_id' => self::COOLING, 'energy_type' => 'Cooling', 'fiscal_year' => 2025, 'location_id' => 11,
        ]));

        return $response->getData(true);
    }

    // --- migration -----------------------------------------------------------

    public function test_every_emirate_row_is_0_95_times_the_loaded_grid_factor(): void
    {
        $grid = EmissionFactor::where('emission_source_id', self::ELECTRICITY)->where('is_default', true)->get();
        $this->assertCount(10, $grid);

        foreach ($grid as $row) {
            $cooling = EmissionFactor::where('emission_source_id', self::COOLING)->where('is_default', true)
                ->where('fuel_type', 'Cooling')->where('region', $row->region)->where('valid_from', $row->valid_from)
                ->pluck('factor_value', 'unit');

            $this->assertEqualsWithDelta(0.95 * $row->factor_value, (float) $cooling['TRh'], 1e-6);
            $this->assertEqualsWithDelta(0.95 * $row->factor_value / 3.5168525, (float) $cooling['kWh'], 1e-6);
        }
    }

    public function test_migration_retires_the_wrong_rows_and_leaves_the_others(): void
    {
        $active = DB::table('emission_factors')->whereIn('id', [149, 151, 10010, 10011, 10012])->pluck('is_active', 'id');

        $this->assertSame([149 => 1, 151 => 1, 10010 => 0, 10011 => 0, 10012 => 1], $active->map(fn ($v) => (int) $v)->all());
        $this->assertSame(
            ['kWh', ['value' => 'TRh', 'label' => 'TRh (ton-hours of cooling)']],
            JsonField::decode(DB::table('emission_source_form_fields')->where('id', 9001)->value('field_options'))
        );
    }

    public function test_migration_is_idempotent_and_reversible(): void
    {
        $count = EmissionFactor::count();
        $this->runMigration('up');
        $this->assertSame($count, EmissionFactor::count());

        $this->runMigration('down');
        $this->assertSame($count - 22, EmissionFactor::count());
        $this->assertSame(2, DB::table('emission_factors')->whereIn('id', [10010, 10011])->where('is_active', 1)->count());

        $this->runMigration('up');
        $this->entry(1, 11, (int) EmissionFactor::where('region', 'Dubai')->where('unit', 'TRh')->value('id'), 10, 'TRh', 1);
        $this->expectException(RuntimeException::class);
        $this->runMigration('down');
    }

    public function test_migration_changes_no_saved_entry(): void
    {
        $this->runMigration('down');
        $this->entry(1, 11, 10011, 1000, 'kWh', 549.0);
        $before = (array) DB::table('measurement_data')->find(1);

        $this->runMigration('up');

        $this->assertSame($before, (array) DB::table('measurement_data')->find(1));
    }

    // --- units ---------------------------------------------------------------

    public function test_every_spelling_of_ton_hours_is_recognised(): void
    {
        foreach (['RT', 'TR', 'RTh', 'TRh', 'TRH', 'RT-h', 'TR-hr', 'ton-hours', 'Ton hour', 'refrigeration tonnes', 'Refrigeration ton-hours'] as $unit) {
            $this->assertSame('TRh', CoolingUnit::normalise($unit), $unit);
        }
        foreach (['kWh', 'MWh', 'tonnes', 'tons', 'litres', null] as $unit) {
            $this->assertSame($unit, CoolingUnit::normalise($unit));
        }
    }

    // --- bills ---------------------------------------------------------------

    public function test_a_ton_hour_bill_uses_its_emirate_and_year(): void
    {
        $dubai = $this->bill(40000, 'TRh', 'Dubai');
        $this->assertSame('TRh', $dubai['calc_unit']);
        $this->assertEqualsWithDelta(40000 * 0.364135, $dubai['co2e_kg'], 0.01);
        $this->assertStringContainsString('0.95 kWh/TRh', $dubai['factor']['reference']);

        $this->assertEqualsWithDelta(40000 * 0.17765, $this->bill(40000, 'TRh', 'Abu Dhabi')['co2e_kg'], 0.01);
        $this->assertEqualsWithDelta(40000 * 0.384275, $this->bill(40000, 'TRh', 'Dubai', '2024-06-30')['co2e_kg'], 0.01);
    }

    public function test_the_same_cooling_in_kwh_gives_the_same_answer(): void
    {
        $this->assertEqualsWithDelta(
            $this->bill(40000, 'TRh', 'Dubai')['co2e_kg'],
            $this->bill(40000 * 3.5168525, 'kWh', 'Dubai')['co2e_kg'],
            0.2
        );
    }

    public function test_an_emirate_without_a_series_gets_the_uae_average_and_says_so(): void
    {
        $line = $this->bill(1000, 'TRh', 'Sharjah');

        $this->assertEqualsWithDelta(432.0, $line['co2e_kg'], 0.001);
        $this->assertContains('No Sharjah cooling factor yet, so the UAE average was used.', $line['notes']);
    }

    // --- quick input ---------------------------------------------------------

    public function test_the_form_uses_the_location_and_accepts_the_old_rt_label(): void
    {
        $this->assertEqualsWithDelta(364.135, (float) $this->preview(['quantity' => 1000, 'unit' => 'TRh'])['calculation']['co2e'], 1e-6);
        $this->assertEqualsWithDelta(364.135, (float) $this->preview(['quantity' => 1000, 'unit' => 'RT'])['calculation']['co2e'], 1e-6);
        $this->assertEqualsWithDelta(177.65, (float) $this->preview(['quantity' => 1000, 'unit' => 'TRh', 'location_id' => 12])['calculation']['co2e'], 1e-6);
        $this->assertEqualsWithDelta(432.0, (float) $this->preview(['quantity' => 1000, 'unit' => 'TRh', 'location_id' => 13])['calculation']['co2e'], 1e-6);
    }

    public function test_the_providers_own_factor_wins(): void
    {
        $result = $this->preview([
            'quantity' => 1000, 'unit' => 'TRh', 'emission_factor_methodology' => 'supplier', 'supplier_emission_factor' => 0.24,
        ]);

        $this->assertEqualsWithDelta(240.0, (float) $result['calculation']['co2e'], 1e-6);
    }

    public function test_the_dewa_option_applies_plant_efficiency_to_cooling_only(): void
    {
        $dewa = ['quantity' => 1000, 'emission_factor_methodology' => 'dewa_grid', 'location_id' => 12];

        $this->assertEqualsWithDelta(364.135, (float) $this->preview($dewa + ['unit' => 'TRh'])['calculation']['co2e'], 1e-6);
        $this->assertEqualsWithDelta(103.54, (float) $this->preview($dewa + ['unit' => 'kWh'])['calculation']['co2e'], 1e-6);
        $this->assertEqualsWithDelta(383.3, (float) $this->preview(['energy_type' => 'Heat', 'unit' => 'kWh'] + $dewa)['calculation']['co2e'], 1e-6);
    }

    public function test_heat_and_steam_defaults_are_unchanged(): void
    {
        $this->assertSame(10012, $this->preview(['quantity' => 1, 'unit' => 'kWh', 'energy_type' => 'Steam'])['factor']['id']);
        $this->assertSame(149, $this->preview(['quantity' => 1, 'unit' => 'kWh', 'energy_type' => 'Heat'])['factor']['id']);
    }

    // --- steam ---------------------------------------------------------------

    private const STEAM_MIGRATION = 'database/migrations/2026_12_21_000001_replace_uae_steam_factor.php';

    public function test_steam_uses_the_epa_boiler_factor_instead_of_the_electricity_one(): void
    {
        $steam = require base_path(self::STEAM_MIGRATION);
        $steam->up();
        $count = EmissionFactor::count();
        $steam->up();
        $this->assertSame($count, EmissionFactor::count());

        $factor = EmissionFactor::where('fuel_type', 'Steam')->where('is_active', true)->sole();
        $perKwh = (66.33 + 0.00125 * 28 + 0.000125 * 265) / 293.07107;
        $this->assertEqualsWithDelta($perKwh, (float) $factor->total_co2e_factor, 1e-6);

        $preview = $this->preview(['quantity' => 1000, 'unit' => 'kWh', 'energy_type' => 'Steam']);
        $this->assertSame($factor->id, $preview['factor']['id']);
        $this->assertEqualsWithDelta(226.56, (float) $preview['calculation']['co2e'], 1e-6);

        // Heat and cooling keep their own.
        $this->assertSame(149, $this->preview(['quantity' => 1, 'unit' => 'kWh', 'energy_type' => 'Heat'])['factor']['id']);

        $steam->down();
        $this->assertSame(10012, $this->preview(['quantity' => 1, 'unit' => 'kWh', 'energy_type' => 'Steam'])['factor']['id']);
    }

    public function test_recalculate_moves_a_saved_steam_entry_only_when_applied(): void
    {
        $this->entry(1, 11, 10012, 120000, 'kWh', 48492.0, null, 'Steam');
        (require base_path(self::STEAM_MIGRATION))->up();
        $this->assertEqualsWithDelta(48492.0, (float) MeasurementData::find(1)->calculated_co2e, 1e-6);

        $this->artisan('emissions:recalculate')->assertSuccessful();
        $this->assertEqualsWithDelta(48492.0, (float) MeasurementData::find(1)->calculated_co2e, 1e-6);

        $this->artisan('emissions:recalculate', ['--apply' => true])->assertSuccessful();
        $this->assertEqualsWithDelta(27187.2, (float) MeasurementData::find(1)->calculated_co2e, 1e-3);
    }

    // --- bulk import ---------------------------------------------------------

    public function test_bulk_import_uses_emirate_year_and_old_templates_still_work(): void
    {
        $this->actAsOwner();
        $source = EmissionSourceMaster::find(self::COOLING);
        $locations = \App\Models\Location::all()->keyBy(fn ($l) => strtolower($l->name));
        $this->mock(\App\Services\PlanEntitlementService::class)
            ->shouldReceive('canWriteForReportingYear')->andReturn(['allowed' => true]);
        $import = new \ReflectionMethod(Scope12BulkImportService::class, 'importSingleRow');

        $cases = [
            ['Dubai HQ', 'RT', 'UAE', 364.135],
            ['Abu Dhabi office', 'TRh', 'UAE', 177.65],
            ['Dubai HQ', 'TRh', 'Abu Dhabi', 177.65],
            // Named, but no factor of its own: the UAE average, not Dubai's.
            ['Dubai HQ', 'TRh', 'Ajman', 432.0],
        ];
        foreach ($cases as [$location, $unit, $region, $expected]) {
            $import->invoke(app(Scope12BulkImportService::class), [
                'location_name' => $location, 'fiscal_year' => 2025, 'entry_date' => null, 'category' => 'heat-steam-cooling',
                'sub_type' => 'Cooling', 'quantity' => 1000.0, 'unit' => $unit, 'region' => $region,
                'fuel_category' => null, 'vehicle_type' => null, 'notes' => null,
            ], $locations, collect(['heat-steam-cooling' => $source]), 1, 1, new \App\Support\ImportDuplicateGuard(), true);

            $saved = MeasurementData::orderByDesc('id')->first();
            $this->assertEqualsWithDelta($expected, (float) $saved->calculated_co2e, 1e-4, "{$location} {$region}");
            $this->assertSame('TRh', $saved->unit);
        }
    }

    // --- recalculation -------------------------------------------------------

    public function test_recalculate_previews_old_cooling_entries_and_only_saves_when_asked(): void
    {
        $this->entry(1, 11, 10011, 1000, 'kWh', 549.0);
        $this->entry(2, 12, 10010, 1000, 'RT', 432.0);
        $this->entry(3, 11, 10011, 1000, 'kWh', 240.0, 0.24);              // provider's own factor
        $this->entry(4, 11, 10012, 1000, 'kWh', 404.1, null, 'Steam');
        $this->entry(5, 11, 10011, 1000, 'kWh', 549.0, null, null);        // saved before fuel_type was filled
        $this->entry(6, 13, 151, 1000, 'kWh', 226.543);

        $this->artisan('emissions:recalculate')->assertSuccessful();
        $this->assertEqualsWithDelta(549.0, (float) MeasurementData::find(1)->calculated_co2e, 1e-6);

        $this->artisan('emissions:recalculate', ['--apply' => true])->assertSuccessful();
        $new = MeasurementData::orderBy('id')->pluck('calculated_co2e', 'id')->map(fn ($v) => (float) $v);
        $this->assertEqualsWithDelta(103.541, $new[1], 1e-3);
        $this->assertEqualsWithDelta(177.65, $new[2], 1e-3);
        $this->assertEqualsWithDelta(240.0, $new[3], 1e-6);
        $this->assertEqualsWithDelta(404.1, $new[4], 1e-6);
        $this->assertEqualsWithDelta(103.541, $new[5], 1e-3);
        $this->assertEqualsWithDelta(122.837, $new[6], 1e-3);
    }
}
