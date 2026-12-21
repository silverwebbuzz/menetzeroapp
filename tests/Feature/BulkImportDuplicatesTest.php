<?php

namespace Tests\Feature;

use App\Models\MeasurementData;
use App\Models\User;
use App\Services\Scope12BulkImportService;
use App\Services\Scope3BulkImportService;
use App\Support\ImportDuplicateGuard;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Uploading an import file again must not count its emissions twice.
 */
class BulkImportDuplicatesTest extends TestCase
{
    private const VANS = 'LDV (Vans, Pickup trucks, SUVs)';
    private const JAN = ['Head office', 2026, '2026-01-31', 'electricity', '', 1000, 'kWh', 'Dubai', '', '', 'January'];
    private const FEB = ['Head office', 2026, '2026-02-28', 'electricity', '', 1000, 'kWh', 'Dubai', '', '', ''];
    private const VAN = ['Head office', 2026, '2026-02-01', 'vehicle', 'Diesel', 1200, 'km', 'UAE', '', '', ''];
    private const CAR = ['Head office', 2026, '2026-02-01', 'vehicle', 'Diesel', 1200, 'km', 'UAE', '', 'Average car', ''];
    private const WASTE = ['Head office', 2026, '2026-12-31', 'Cat 5', 'Mixed - Landfill', 24.5, 'tonnes', ''];

    protected function setUp(): void
    {
        parent::setUp();

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach ([[57, 'Electricity', 'Scope 2', 'electricity'], [60, 'Vehicles', 'Scope 1', 'vehicle'], [70, 'Waste', 'Scope 3', 'waste-operations']] as [$id, $name, $scope, $slug]) {
            DB::table('emission_sources_master')->insert([
                'id' => $id, 'name' => $name, 'description' => '', 'scope' => $scope, 'quick_input_slug' => $slug, 'is_active' => 1, 'is_quick_input' => 1,
            ]);
        }
        foreach ([
            [1, 57, null, null, null, '0.4', 'kWh', 'Dubai'],
            [2, 60, 'Diesel', self::VANS, 'Average (up to 3.5 tonnes)', '0.25', 'km', 'UAE'],
            [3, 60, 'Diesel', 'Cars', 'Average car', '0.17', 'km', 'UAE'],
            [5, 60, 'Diesel', null, null, '2.5', 'litres', 'UAE'],
            [4, 70, 'Mixed - Landfill', null, null, '500', 'tonnes', 'UAE'],
        ] as [$id, $source, $fuel, $category, $vehicle, $value, $unit, $region]) {
            DB::table('emission_factors')->insert([
                'id' => $id, 'emission_source_id' => $source, 'fuel_type' => $fuel, 'vehicle_category' => $category, 'vehicle_type' => $vehicle, 'factor_value' => $value,
                'unit' => $unit, 'region' => $region, 'valid_from' => 2020, 'is_active' => 1, 'is_default' => 1, 'source_standard' => 'UAE',
            ]);
        }
        DB::table('companies')->insert([
            'id' => 1, 'name' => 'Acme', 'slug' => 'acme', 'email' => 'a@example.test', 'country' => 'UAE',
            'sector' => 'Services', 'industry' => 'Offices', 'company_type' => 'client',
        ]);
        DB::table('locations')->insert([
            ['id' => 11, 'company_id' => 1, 'name' => 'Head office', 'city' => 'Dubai', 'is_active' => 1],
            ['id' => 12, 'company_id' => 1, 'name' => 'Shop', 'city' => 'Dubai', 'is_active' => 1],
        ]);
        DB::table('subscription_plans')->insert([
            'id' => 3, 'plan_code' => 'client_carbon', 'plan_name' => 'Carbon', 'plan_category' => 'client', 'price_annual' => 1, 'is_active' => 1,
            'limits' => json_encode(['scope3_records_per_form' => 12]),
        ]);
        DB::table('client_subscriptions')->insert([
            'company_id' => 1, 'subscription_plan_id' => 3, 'status' => 'active', 'started_at' => now()->subMonth(),
            'expires_at' => now()->addMonths(11), 'reporting_year' => 2026,
        ]);
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        $user = new User();
        $user->forceFill(['name' => 'Owner', 'email' => 'o@example.test', 'password' => 'secret'])->save();
        DB::table('user_company_roles')->insert(['user_id' => $user->id, 'company_id' => 1, 'company_custom_role_id' => null, 'is_active' => 1]);
        $this->actingAs($user);
    }

    private function import(array $rows, bool $allowDuplicates = false): array
    {
        return app(Scope12BulkImportService::class)->importRows([Scope12BulkImportService::HEADERS, ...$rows], 1, auth()->id(), $allowDuplicates);
    }

    private function upload(string $route, array $headers, array $rows, array $extra = []): TestResponse
    {
        $csv = implode("\n", array_map(fn ($row) => implode(',', $row), [$headers, ...$rows]));

        return $this->post(route($route), ['import_file' => UploadedFile::fake()->createWithContent('data.csv', $csv)] + $extra);
    }

    public function test_the_same_file_twice_adds_nothing_the_second_time(): void
    {
        $this->assertSame(2, $this->import([self::JAN, self::FEB])['imported']);
        $total = (float) DB::table('measurements')->sum('total_co2e');
        $this->assertEqualsWithDelta(800, $total, 0.001);

        $again = $this->import([self::JAN, self::FEB]);

        $this->assertSame([0, [2, 3], []], [$again['imported'], $again['duplicates'], $again['errors']]);
        $this->assertSame(2, MeasurementData::count());
        $this->assertEqualsWithDelta($total, (float) DB::table('measurements')->sum('total_co2e'), 0.001);
    }

    public function test_a_bad_row_is_listed_and_the_corrected_file_adds_only_that_row(): void
    {
        $noUnit = self::FEB;
        $noUnit[6] = '';
        $unknown = self::FEB;
        $unknown[3] = 'sunshine';

        $first = $this->import([$noUnit, self::JAN, $unknown]);
        $this->assertSame(1, $first['imported']);
        $this->assertSame(['Row 2: Unit is required.', 'Row 4: Unknown category "sunshine".'], $first['errors']);

        $second = $this->import([self::FEB, self::JAN]);
        $this->assertSame([1, [3]], [$second['imported'], $second['duplicates']]);
        $this->assertSame(2, MeasurementData::count());
    }

    public function test_rows_that_differ_in_date_amount_site_or_vehicle_are_new(): void
    {
        $this->import([self::JAN, self::VAN]);

        $amount = self::JAN;
        $amount[5] = 1000.5;
        $site = self::JAN;
        $site[0] = 'Shop';
        $noDate = self::JAN;
        $noDate[2] = '';

        $result = $this->import([self::FEB, $amount, $site, $noDate, self::CAR]);
        $this->assertSame([5, []], [$result['imported'], $result['duplicates']]);
    }

    public function test_notes_and_letter_case_do_not_make_a_row_new(): void
    {
        $this->import([self::JAN, self::VAN]);
        $jan = self::JAN;
        $jan[0] = 'HEAD OFFICE';
        $jan[10] = 'Checked';
        $van = self::VAN;
        $van[4] = 'diesel';

        $this->assertSame([2, 3], $this->import([$jan, $van])['duplicates']);
    }

    public function test_two_real_rows_that_look_the_same_are_both_kept_once(): void
    {
        $first = $this->import([self::VAN, self::VAN]);
        $this->assertSame([2, [3]], [$first['imported'], $first['repeats']]);

        $this->assertSame([2, 3], $this->import([self::VAN, self::VAN])['duplicates']);

        // A third van in a later file is new; the first two are not.
        $third = $this->import([self::VAN, self::VAN, self::VAN]);
        $this->assertSame([1, [2, 3]], [$third['imported'], $third['duplicates']]);
    }

    public function test_each_vehicle_row_gets_the_factor_of_its_own_type(): void
    {
        $litres = self::VAN;
        [$litres[5], $litres[6]] = [100, 'litres'];
        $unknown = self::VAN;
        $unknown[9] = 'Spaceship';

        $result = $this->import([self::VAN, self::CAR, $litres, $unknown]);

        $this->assertSame([300.0, 204.0, 250.0], MeasurementData::orderBy('id')->get()->map(fn ($e) => (float) $e->calculated_co2e)->all());
        $this->assertCount(1, $result['errors']);
        $this->assertStringContainsString('vehicle type "Spaceship"', $result['errors'][0]);
    }

    public function test_the_option_imports_matching_rows(): void
    {
        $this->import([self::VAN]);

        $this->assertSame(1, $this->import([self::VAN], true)['imported']);
        $this->assertSame(2, MeasurementData::count());
    }

    public function test_own_headings_with_capitals_are_read(): void
    {
        $headers = ['Location Name', 'Fiscal Year', 'Entry Date', 'Category', 'Sub Type', 'Quantity', 'Unit', 'Region', 'Fuel Category', 'Vehicle Type', 'Notes'];

        $this->assertSame(1, app(Scope12BulkImportService::class)->importRows([$headers, self::JAN], 1, auth()->id())['imported']);
    }

    public function test_the_upload_page_explains_what_happened(): void
    {
        $send = fn (array $rows, array $extra = []) => $this->upload('quick-input.bulk-import.import', Scope12BulkImportService::HEADERS, $rows, $extra);

        $send([self::JAN])->assertRedirect(route('quick-input.index'))->assertSessionHas('success', 'Successfully imported 1 Scope 1 & 2 entry.');

        $send([self::JAN])->assertRedirect(route('quick-input.bulk-import.index'))->assertSessionMissing('error')
            ->assertSessionHas('success', 'Nothing new to import. 1 row was already saved and not added again.');
        $this->get(route('quick-input.bulk-import.index'))->assertOk()->assertSee('Already saved, so not added again: row 2.')
            ->assertSee('name="allow_duplicates"', false);

        $send([self::JAN, self::FEB])->assertRedirect(route('quick-input.index'))
            ->assertSessionHas('success', 'Successfully imported 1 Scope 1 & 2 entry. 1 row was already saved and not added again.');

        $send([self::JAN], ['allow_duplicates' => '1']);
        $this->assertSame(3, MeasurementData::count());
    }

    public function test_the_owner_gets_an_upload_button_for_both_imports(): void
    {
        $html = $this->get(route('quick-input.bulk-import.index'))->assertOk()->assertDontSee('You need add permission')->getContent();

        $this->assertSame(1, substr_count($html, 'id="import_file"'));
        $this->assertGreaterThanOrEqual(1, substr_count($html, 'Upload &amp; import'));
    }

    public function test_scope_3_has_the_same_check(): void
    {
        $send = fn (array $extra = []) => $this->upload('quick-input.scope3-bulk-import.import', Scope3BulkImportService::HEADERS, [self::WASTE], $extra);

        $send()->assertSessionHas('success', 'Successfully imported 1 Scope 3 entry.');
        $send()->assertSessionHas('success', 'Nothing new to import. 1 row was already saved and not added again.');
        $this->assertSame(1, MeasurementData::count());

        $send(['allow_duplicates' => '1']);
        $this->assertSame(2, MeasurementData::count());
    }

    public function test_row_numbers_are_shortened(): void
    {
        $this->assertSame('2-4, 9, 11-12', ImportDuplicateGuard::rowList([2, 3, 4, 9, 11, 12]));
    }

    public function test_a_scope_3_file_can_use_the_whole_yearly_allowance_and_no_more(): void
    {
        $rows = array_map(fn (int $tonnes) => array_replace(self::WASTE, [5 => $tonnes]), range(1, 13));
        $import = fn () => app(Scope3BulkImportService::class)->importRows([Scope3BulkImportService::HEADERS, ...$rows], 1, auth()->id());

        $first = $import();
        $this->assertSame([12, 1], [$first['imported'], count($first['errors'])]);
        $this->assertStringStartsWith('Row 14:', $first['errors'][0]);

        // Saved rows are recognised even when the allowance is used up.
        $this->assertSame(range(2, 13), $import()['duplicates']);
    }
}
