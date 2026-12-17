<?php

namespace Tests\Feature;

use App\Http\Controllers\QuickInputController;
use App\Models\Company;
use App\Models\EmissionFactor;
use App\Models\EmissionSourceMaster;
use App\Models\Location;
use App\Models\MeasurementData;
use App\Models\User;
use App\Services\EmissionCalculationService;
use App\Services\GridRegionResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/**
 * Grid electricity by emirate and year, against a copy of the live factor rows
 * (read from production on 2026-12-17).
 */
class GridEmissionFactorTest extends TestCase
{
    private const ELECTRICITY = 57;
    private const NATURAL_GAS = 52;
    private const MIGRATION = 'database/migrations/2026_12_17_000000_add_ewec_abu_dhabi_grid_factors.php';

    protected function setUp(): void
    {
        parent::setUp();

        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        DB::table('emission_sources_master')->insert([
            ['id' => self::ELECTRICITY, 'name' => 'Electricity', 'description' => 'Purchased electricity', 'scope' => 'Scope 2', 'quick_input_slug' => 'electricity', 'is_quick_input' => 1, 'emission_type' => 'electricity'],
            ['id' => self::NATURAL_GAS, 'name' => 'Natural Gas', 'description' => 'Stationary combustion', 'scope' => 'Scope 1', 'quick_input_slug' => 'natural-gas', 'is_quick_input' => 1, 'emission_type' => 'combustion'],
        ]);

        // The seven live electricity rows, as production returned them.
        $live = [
            [79, 'UAE', '0.404100', 2024, 0, 'UAE ele. (DEWA)'],
            [80, 'UAE', '0.495000', 2024, 0, 'MOCCAE'],
            [10001, 'Dubai', '0.404100', 2023, 1, 'DEWA Sustainability Report 2023'],
            [10002, 'Abu Dhabi', '0.410000', 2019, 1, 'EAD GHG Inventory Abu Dhabi Emirate 2019'],
            [10003, 'UAE', '0.358200', 2023, 0, 'IEA Emissions Factors 2025'],
            [10004, 'UAE', '0.358200', 2023, 1, 'IEA Emissions Factors 2025'],
            [10005, 'Sharjah', '0.358200', 2023, 1, 'IEA Emissions Factors 2025, pending SEWA'],
        ];
        foreach ($live as [$id, $region, $value, $year, $default, $ref]) {
            DB::table('emission_factors')->insert([
                'id' => $id, 'emission_source_id' => self::ELECTRICITY, 'factor_value' => $value, 'unit' => 'kWh',
                'region' => $region, 'valid_from' => $year, 'is_active' => 1, 'is_default' => $default,
                'source_standard' => 'UAE', 'source_reference' => $ref,
            ]);
        }

        DB::table('emission_factors')->insert([
            'id' => 75, 'emission_source_id' => self::NATURAL_GAS, 'factor_value' => '2.026330', 'total_co2e_factor' => '2.026330',
            'unit' => 'cubic metres', 'region' => 'UAE', 'valid_from' => 2026, 'is_active' => 1, 'is_default' => 1,
            'fuel_type' => 'Natural gas', 'source_standard' => 'DEFRA',
        ]);

        DB::table('companies')->insert([
            ['id' => 1, 'name' => 'Abu Dhabi Co', 'slug' => 'ad-co', 'email' => 'ad@example.test', 'emirate' => 'Abu Dhabi'],
            ['id' => 2, 'name' => 'Dubai Co', 'slug' => 'dxb-co', 'email' => 'dxb@example.test', 'emirate' => 'Dubai'],
            ['id' => 3, 'name' => 'No Emirate Co', 'slug' => 'none-co', 'email' => 'none@example.test', 'emirate' => null],
        ]);

        DB::table('locations')->insert([
            ['id' => 11, 'company_id' => 1, 'name' => 'HQ', 'city' => 'Abu Dhabi'],
            ['id' => 12, 'company_id' => 1, 'name' => 'Al Ain plant', 'city' => 'Al Ain'],
            ['id' => 13, 'company_id' => 1, 'name' => 'Dubai branch', 'city' => 'Dubai Marina'],
            ['id' => 14, 'company_id' => 1, 'name' => 'Unnamed site', 'city' => null],
            ['id' => 21, 'company_id' => 2, 'name' => 'DXB HQ', 'city' => ''],
            ['id' => 31, 'company_id' => 3, 'name' => 'Ajman site', 'city' => 'Ajman'],
            ['id' => 32, 'company_id' => 3, 'name' => 'Unknown', 'city' => 'Somewhere'],
        ]);

        $this->runMigration('up');
    }

    private function runMigration(string $direction): void
    {
        (require base_path(self::MIGRATION))->{$direction}();
    }

    private function select(string $region, ?int $year): EmissionFactor
    {
        return app(EmissionCalculationService::class)->selectEmissionFactor(self::ELECTRICITY, [
            'region' => $region, 'unit' => 'kWh', 'reporting_year' => $year,
        ]);
    }

    // --- migration -----------------------------------------------------------

    public function test_migration_adds_the_five_ewec_actuals_and_retires_the_2019_default(): void
    {
        $ewec = EmissionFactor::where('region', 'Abu Dhabi')->where('source_reference', 'like', 'EWEC%')
            ->orderBy('valid_from')->get();

        $this->assertSame(['0.231000', '0.251000', '0.227000', '0.243000', '0.187000'], $ewec->pluck('factor_value')->all());
        $this->assertSame([2021, 2022, 2023, 2024, 2025], $ewec->pluck('valid_from')->map(fn ($y) => (int) $y)->all());
        $this->assertTrue($ewec->every(fn ($f) => $f->is_default && $f->is_active && $f->id > 10005));
        $this->assertSame(0, (int) DB::table('emission_factors')->where('id', 10002)->value('is_default'));
        $this->assertSame(1, (int) DB::table('emission_factors')->where('id', 10002)->value('is_active'));
    }

    public function test_migration_is_idempotent_and_reversible(): void
    {
        $this->runMigration('up');
        $this->assertSame(5, EmissionFactor::where('source_reference', 'like', 'EWEC%')->count());

        $this->runMigration('down');
        $this->assertSame(0, EmissionFactor::where('source_reference', 'like', 'EWEC%')->count());
        $this->assertSame(1, (int) DB::table('emission_factors')->where('id', 10002)->value('is_default'));
    }

    // --- selection -----------------------------------------------------------

    public function test_abu_dhabi_takes_the_edition_for_the_reporting_year(): void
    {
        $this->assertSame('0.187000', $this->select('Abu Dhabi', 2025)->factor_value);
        $this->assertSame('0.243000', $this->select('Abu Dhabi', 2024)->factor_value);
        $this->assertSame('0.231000', $this->select('Abu Dhabi', 2021)->factor_value);
        // No 2026 actual yet: the latest published one.
        $this->assertSame('0.187000', $this->select('Abu Dhabi', 2026)->factor_value);
        // Before the series starts: the earliest edition.
        $this->assertSame('0.231000', $this->select('Abu Dhabi', 2019)->factor_value);
    }

    public function test_other_regions_are_unchanged(): void
    {
        foreach ([2019, 2024, 2025, 2026, null] as $year) {
            $this->assertSame(10004, $this->select('UAE', $year)->id, "UAE {$year}");
            $this->assertSame(10001, $this->select('Dubai', $year)->id, "Dubai {$year}");
            $this->assertSame(10005, $this->select('Sharjah', $year)->id, "Sharjah {$year}");
        }
    }

    public function test_selection_without_a_year_behaves_as_before_for_other_sources(): void
    {
        $factor = app(EmissionCalculationService::class)->selectEmissionFactor(self::NATURAL_GAS, [
            'region' => 'UAE', 'fuel_type' => 'Natural gas', 'unit' => 'cubic metres',
        ]);

        $this->assertSame(75, $factor->id);
    }

    // --- emirate resolution --------------------------------------------------

    public function test_emirate_comes_from_the_location_city_then_the_company(): void
    {
        $resolver = app(GridRegionResolver::class);
        $region = fn (int $locationId) => $resolver->regionFor(self::ELECTRICITY, Location::find($locationId));

        $this->assertSame('Abu Dhabi', $region(11));
        $this->assertSame('Abu Dhabi', $region(12), 'Al Ain is in Abu Dhabi');
        $this->assertSame('Dubai', $region(13), 'city beats the company emirate');
        $this->assertSame('Abu Dhabi', $region(14), 'no city: company emirate');
        $this->assertSame('Dubai', $region(21));
        $this->assertSame('UAE', $region(31), 'Ajman has no factor of its own: national, not another emirate');
        $this->assertSame('UAE', $region(32));
        $this->assertSame('UAE', $resolver->regionFor(self::ELECTRICITY, null));
    }

    // --- controller ----------------------------------------------------------

    private function conditionsFor(array $input): array
    {
        $user = new class extends User {
            public function getActiveCompany()
            {
                return Company::find(1);
            }
        };
        $user->id = 999;
        $this->actingAs($user);

        $controller = app(QuickInputController::class);
        $method = new \ReflectionMethod($controller, 'buildFactorConditions');

        return $method->invoke($controller, new Request($input), EmissionSourceMaster::find(self::ELECTRICITY), 'kWh');
    }

    public function test_electricity_conditions_use_the_location_and_year(): void
    {
        $conditions = $this->conditionsFor(['location_id' => 12, 'fiscal_year' => '2024']);
        $this->assertSame('Abu Dhabi', $conditions['region']);
        $this->assertSame(2024, $conditions['reporting_year']);
        $this->assertSame('0.243000', app(EmissionCalculationService::class)->selectEmissionFactor(self::ELECTRICITY, $conditions)->factor_value);

        // The script's old default of 'UAE' must not override the location.
        $this->assertSame('Abu Dhabi', $this->conditionsFor(['location_id' => 11, 'fiscal_year' => 2025, 'region' => 'UAE'])['region']);

        // Another company's location is ignored.
        $this->assertSame('UAE', $this->conditionsFor(['location_id' => 21, 'fiscal_year' => 2025])['region']);
    }

    public function test_renewable_share_blends_the_location_grid_factor_not_a_fixed_number(): void
    {
        $controller = app(QuickInputController::class);
        $method = new \ReflectionMethod($controller, 'resolveSupplierEmissionFactor');
        $request = new Request(['scope2_method' => 'market', 'renewable_percent' => 50]);

        $blended = $method->invoke($controller, $request, EmissionSourceMaster::find(self::ELECTRICITY), $this->select('Abu Dhabi', 2025));

        $this->assertEqualsWithDelta(0.0935, $blended, 1e-9);
    }

    // --- recalculation -------------------------------------------------------

    private function entry(int $id, int $locationId, int $year, int $sourceId, float $qty, string $unit, int $factorId, float $co2e, ?float $supplier = null): void
    {
        DB::table('measurements')->insertOrIgnore([
            'id' => $locationId * 10000 + $year, 'location_id' => $locationId, 'period_start' => "{$year}-01-01", 'period_end' => "{$year}-12-31",
            'frequency' => 'annually', 'fiscal_year' => $year, 'fiscal_year_start_month' => 'January', 'created_by' => 1,
        ]);
        DB::table('measurement_data')->insert([
            'id' => $id, 'measurement_id' => $locationId * 10000 + $year, 'emission_source_id' => $sourceId, 'field_name' => 'quick_input',
            'quantity' => $qty, 'unit' => $unit, 'calculated_co2e' => $co2e, 'emission_factor_id' => $factorId,
            'scope' => $sourceId === self::ELECTRICITY ? 'Scope 2' : 'Scope 1',
            'scope2_method' => $sourceId === self::ELECTRICITY ? ($supplier ? 'market' : 'location') : null,
            'supplier_emission_factor' => $supplier,
        ]);
    }

    public function test_recalculate_is_a_dry_run_unless_applied(): void
    {
        $this->entry(1, 11, 2025, self::ELECTRICITY, 10000, 'kWh', 10004, 3582.0);

        $this->artisan('emissions:recalculate')->assertSuccessful();

        $this->assertSame(3582.0, (float) MeasurementData::find(1)->calculated_co2e);
    }

    public function test_recalculate_applies_emirate_year_and_corrected_factor_values(): void
    {
        $this->entry(1, 11, 2025, self::ELECTRICITY, 10000, 'kWh', 10004, 3582.0);    // Abu Dhabi 2025 -> 0.187
        $this->entry(2, 12, 2024, self::ELECTRICITY, 10000, 'kWh', 10004, 3582.0);    // Al Ain 2024 -> 0.243
        $this->entry(3, 13, 2025, self::ELECTRICITY, 10000, 'kWh', 10004, 3582.0);    // Dubai -> 0.4041
        $this->entry(4, 32, 2025, self::ELECTRICITY, 10000, 'kWh', 10004, 3582.0);    // unknown -> unchanged
        $this->entry(5, 11, 2025, self::NATURAL_GAS, 1000, 'cubic metres', 75, 2066.946); // old 2024 value
        $this->entry(6, 11, 2025, self::ELECTRICITY, 10000, 'kWh', 10004, 1000.0, 0.1); // user factor: untouched

        $this->artisan('emissions:recalculate', ['--apply' => true])->assertSuccessful();

        $this->assertEqualsWithDelta(1870.0, (float) MeasurementData::find(1)->calculated_co2e, 1e-6);
        $this->assertEqualsWithDelta(2430.0, (float) MeasurementData::find(2)->calculated_co2e, 1e-6);
        $this->assertEqualsWithDelta(4041.0, (float) MeasurementData::find(3)->calculated_co2e, 1e-6);
        $this->assertEqualsWithDelta(3582.0, (float) MeasurementData::find(4)->calculated_co2e, 1e-6);
        $this->assertEqualsWithDelta(2026.33, (float) MeasurementData::find(5)->calculated_co2e, 1e-6);
        $this->assertEqualsWithDelta(1000.0, (float) MeasurementData::find(6)->calculated_co2e, 1e-6);
        $this->assertSame(10001, (int) MeasurementData::find(3)->emission_factor_id);

        // Totals follow: location 11 / 2025 holds entries 1, 5 and 6.
        $measurement = DB::table('measurements')->where('id', 11 * 10000 + 2025)->first();
        $this->assertEqualsWithDelta(1870.0 + 1000.0, (float) $measurement->scope_2_co2e, 1e-6);
        $this->assertEqualsWithDelta(2026.33, (float) $measurement->scope_1_co2e, 1e-6);
    }

    public function test_recalculate_skips_orphaned_entries(): void
    {
        $this->entry(1, 11, 2025, self::ELECTRICITY, 10000, 'kWh', 10004, 3582.0);
        // Its measurement is gone: no report reads it, so it is left alone.
        DB::table('measurement_data')->insert([
            'id' => 2, 'measurement_id' => 987654, 'emission_source_id' => self::ELECTRICITY, 'field_name' => 'quick_input',
            'quantity' => 10000, 'unit' => 'kWh', 'calculated_co2e' => 4041.0, 'emission_factor_id' => 10001,
            'scope' => 'Scope 2', 'scope2_method' => 'location',
        ]);

        $this->artisan('emissions:recalculate', ['--apply' => true])
            ->expectsOutputToContain('1 orphaned')
            ->assertSuccessful();

        $this->assertEqualsWithDelta(1870.0, (float) MeasurementData::find(1)->calculated_co2e, 1e-6);
        $this->assertEqualsWithDelta(4041.0, (float) MeasurementData::find(2)->calculated_co2e, 1e-6);
        $this->assertSame(10001, (int) MeasurementData::find(2)->emission_factor_id);
    }

    public function test_recalculate_keeps_a_saved_emirate_the_location_cannot_confirm(): void
    {
        // Location 32 has no recognisable city and its company no emirate; the
        // entry was saved against Dubai (bulk import names the region).
        $this->entry(1, 32, 2025, self::ELECTRICITY, 10000, 'kWh', 10001, 4041.0);

        $this->artisan('emissions:recalculate', ['--apply' => true])->assertSuccessful();

        $this->assertSame(10001, (int) MeasurementData::find(1)->emission_factor_id);
        $this->assertEqualsWithDelta(4041.0, (float) MeasurementData::find(1)->calculated_co2e, 1e-6);
    }

    public function test_recalculate_groups_errors_instead_of_one_line_each(): void
    {
        $this->entry(1, 11, 2025, self::NATURAL_GAS, 10, 'barrels', 75, 1.0);
        $this->entry(2, 11, 2025, self::NATURAL_GAS, 20, 'barrels', 75, 2.0);

        $this->artisan('emissions:recalculate')
            ->expectsOutputToContain('2 errors')
            ->expectsOutputToContain('2 entries: No unit conversion available from barrels to cubic metres')
            ->assertSuccessful();
    }

    public function test_dewa_grid_cooling_uses_the_dubai_electricity_factor(): void
    {
        $controller = app(QuickInputController::class);
        $method = new \ReflectionMethod($controller, 'resolveHeatSteamCoolingEmissionFactor');

        $factor = $method->invoke($controller, new Request(['emission_factor_methodology' => 'dewa_grid', 'fiscal_year' => 2025]));

        $this->assertEqualsWithDelta(0.4041, $factor, 1e-9);
    }

    public function test_recalculate_can_be_limited_to_one_company(): void
    {
        $this->entry(1, 11, 2025, self::ELECTRICITY, 10000, 'kWh', 10004, 3582.0);
        $this->entry(2, 21, 2025, self::ELECTRICITY, 10000, 'kWh', 10004, 3582.0);

        $this->artisan('emissions:recalculate', ['--apply' => true, '--company' => [2]])->assertSuccessful();

        $this->assertEqualsWithDelta(3582.0, (float) MeasurementData::find(1)->calculated_co2e, 1e-6);
        $this->assertEqualsWithDelta(4041.0, (float) MeasurementData::find(2)->calculated_co2e, 1e-6);
    }

    // --- DEWA Dubai series ---------------------------------------------------

    private const DEWA_MIGRATION = 'database/migrations/2026_12_17_000004_add_dewa_dubai_grid_factors.php';

    private function runDewaMigration(string $direction): void
    {
        (require base_path(self::DEWA_MIGRATION))->{$direction}();
    }

    public function test_dewa_migration_loads_the_published_series_and_retires_0_4041(): void
    {
        $this->runDewaMigration('up');

        $dewa = EmissionFactor::where('region', 'Dubai')->where('source_reference', 'like', 'DEWA Sustainability Report 2025%')
            ->orderBy('valid_from')->get();

        $this->assertSame(['0.429300', '0.403500', '0.397900', '0.404500', '0.383300'], $dewa->pluck('factor_value')->all());
        $this->assertSame($dewa->pluck('factor_value')->all(), $dewa->pluck('total_co2e_factor')->all());
        // CO2e, not CO2: no per-gas split is claimed.
        $this->assertTrue($dewa->every(fn ($f) => $f->co2_factor === null && $f->is_default && $f->is_active));
        $this->assertSame(0, (int) DB::table('emission_factors')->where('id', 10001)->value('is_default'));
        $this->assertSame(1, (int) DB::table('emission_factors')->where('id', 10001)->value('is_active'));

        // Abu Dhabi and the national rows are untouched.
        $this->assertSame('0.187000', $this->select('Abu Dhabi', 2025)->factor_value);
        $this->assertSame(10004, $this->select('UAE', 2025)->id);
    }

    public function test_dubai_takes_the_dewa_edition_for_the_reporting_year(): void
    {
        $this->runDewaMigration('up');

        $this->assertSame('0.383300', $this->select('Dubai', 2025)->factor_value);
        $this->assertSame('0.404500', $this->select('Dubai', 2024)->factor_value);
        $this->assertSame('0.397900', $this->select('Dubai', 2023)->factor_value);
        $this->assertSame('0.429300', $this->select('Dubai', 2021)->factor_value);
        $this->assertSame('0.383300', $this->select('Dubai', 2026)->factor_value);
        $this->assertSame('0.429300', $this->select('Dubai', 2019)->factor_value);
    }

    public function test_dewa_migration_is_idempotent_and_refuses_to_roll_back_under_entries(): void
    {
        $this->runDewaMigration('up');
        $this->runDewaMigration('up');
        $this->assertSame(5, EmissionFactor::where('source_reference', 'like', 'DEWA Sustainability Report 2025%')->count());

        $this->runDewaMigration('down');
        $this->assertSame(0, EmissionFactor::where('source_reference', 'like', 'DEWA Sustainability Report 2025%')->count());
        $this->assertSame(1, (int) DB::table('emission_factors')->where('id', 10001)->value('is_default'));

        $this->runDewaMigration('up');
        $this->entry(1, 13, 2025, self::ELECTRICITY, 10000, 'kWh', $this->select('Dubai', 2025)->id, 3833.0);

        $this->expectException(RuntimeException::class);
        $this->runDewaMigration('down');
    }

    public function test_recalculate_moves_dubai_entries_onto_their_year(): void
    {
        $this->entry(1, 13, 2025, self::ELECTRICITY, 10000, 'kWh', 10001, 4041.0);   // Dubai 2025 -> 0.3833
        $this->entry(2, 21, 2024, self::ELECTRICITY, 10000, 'kWh', 10001, 4041.0);   // Dubai 2024 -> 0.4045
        $this->entry(3, 32, 2025, self::ELECTRICITY, 10000, 'kWh', 10001, 4041.0);   // saved as Dubai, location silent
        $this->runDewaMigration('up');

        $this->artisan('emissions:recalculate', ['--apply' => true])->assertSuccessful();

        $this->assertEqualsWithDelta(3833.0, (float) MeasurementData::find(1)->calculated_co2e, 1e-6);
        $this->assertEqualsWithDelta(4045.0, (float) MeasurementData::find(2)->calculated_co2e, 1e-6);
        $this->assertEqualsWithDelta(3833.0, (float) MeasurementData::find(3)->calculated_co2e, 1e-6);
        $this->assertSame('Dubai', EmissionFactor::find(MeasurementData::find(3)->emission_factor_id)->region);
    }

    public function test_dewa_grid_cooling_follows_the_dewa_year(): void
    {
        $this->runDewaMigration('up');

        $controller = app(QuickInputController::class);
        $method = new \ReflectionMethod($controller, 'resolveHeatSteamCoolingEmissionFactor');

        $this->assertEqualsWithDelta(0.3833, $method->invoke($controller, new Request(['emission_factor_methodology' => 'dewa_grid', 'fiscal_year' => 2025])), 1e-9);
        $this->assertEqualsWithDelta(0.3979, $method->invoke($controller, new Request(['emission_factor_methodology' => 'dewa_grid', 'fiscal_year' => 2023])), 1e-9);
    }

    public function test_recalculate_settles_after_one_apply_despite_stored_rounding(): void
    {
        // 1234.5678 m3 x 2.02633 has more places than the decimal:4 column
        // keeps, which used to show as a change on every run.
        $this->entry(1, 11, 2025, self::NATURAL_GAS, 1234.5678, 'cubic metres', 75, 1.0);

        $this->artisan('emissions:recalculate', ['--apply' => true])
            ->expectsOutputToContain('Saved 1 entries')
            ->assertSuccessful();

        $this->artisan('emissions:recalculate')
            ->doesntExpectOutputToContain('Dry run: nothing was written')
            ->assertSuccessful();

        $this->assertEqualsWithDelta(1234.5678 * 2.02633, (float) MeasurementData::find(1)->calculated_co2e, 0.00005);
    }
}
