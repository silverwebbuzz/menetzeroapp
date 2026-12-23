<?php

namespace Tests\Feature;

use App\Http\Controllers\EadMrvController;
use App\Models\Company;
use App\Models\EadFacility;
use App\Models\EadTemplateUpload;
use App\Models\Location;
use App\Models\User;
use App\Services\Ead\EadEmissionsService;
use App\Services\Ead\EadFacilityService;
use App\Services\Ead\EadWorkbookBuilder;
use App\Services\PlanEntitlementService;
use App\Support\Ead\EadTemplateLayout;
use App\Support\Ead\XlsxCellWriter;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\FakeEadTemplate;
use Tests\TestCase;
use ZipArchive;

/**
 * Abu Dhabi EAD Facility MRV, phases 1 and 2: the per-site threshold check
 * on EAD's basis (Scope 1, CO2 + CH4 at AR5, calendar year) and filling the
 * operator's own copy of EAD's workbook without disturbing anything else in it.
 */
class EadMrvTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        DB::table('emission_sources_master')->insert([
            ['id' => 52, 'name' => 'Natural Gas', 'description' => '', 'scope' => 'Scope 1', 'subcategory' => null, 'quick_input_slug' => 'natural-gas', 'is_quick_input' => 1, 'emission_type' => 'combustion'],
            ['id' => 53, 'name' => 'Refrigerants', 'description' => '', 'scope' => 'Scope 1', 'subcategory' => null, 'quick_input_slug' => 'refrigerants', 'is_quick_input' => 1, 'emission_type' => 'fugitive'],
            ['id' => 54, 'name' => 'Diesel', 'description' => '', 'scope' => 'Scope 1', 'subcategory' => null, 'quick_input_slug' => 'diesel', 'is_quick_input' => 1, 'emission_type' => 'combustion'],
            ['id' => 57, 'name' => 'Electricity', 'description' => '', 'scope' => 'Scope 2', 'subcategory' => null, 'quick_input_slug' => 'electricity', 'is_quick_input' => 1, 'emission_type' => 'electricity'],
        ]);

        foreach ([
            [75, 52, 'cubic metres', 'DEFRA', 'DESNZ 2025 Fuels: natural gas', 'AR6'],
            [76, 53, 'kg', 'IPCC', 'IPCC AR6 GWP R-410A', null],
            [77, 54, 'litres', 'DEFRA', 'DESNZ 2025 Fuels: diesel', null],
            [10001, 57, 'kWh', 'UAE', 'EWEC 2025', null],
        ] as [$id, $source, $unit, $standard, $reference, $gwp]) {
            DB::table('emission_factors')->insert([
                'id' => $id, 'emission_source_id' => $source, 'factor_value' => 1, 'unit' => $unit, 'region' => 'UAE',
                'is_active' => 1, 'is_default' => 1, 'source_standard' => $standard, 'source_reference' => $reference,
                'gwp_version' => $gwp,
            ]);
        }

        DB::table('companies')->insert([
            ['id' => 1, 'name' => 'Gulf Metals LLC', 'slug' => 'gulf', 'email' => 'g@example.test', 'emirate' => 'Dubai', 'license_no' => 'CN-1234567'],
            ['id' => 2, 'name' => 'Other Co', 'slug' => 'other', 'email' => 'o@example.test', 'emirate' => 'Abu Dhabi', 'license_no' => null],
        ]);
        DB::table('locations')->insert([
            ['id' => 11, 'company_id' => 1, 'name' => 'Mussafah plant', 'city' => 'Mussafah', 'address' => 'Plot 12, M-40', 'is_active' => 1],
            ['id' => 12, 'company_id' => 1, 'name' => 'Dubai office', 'city' => 'Dubai Marina', 'address' => null, 'is_active' => 1],
            ['id' => 21, 'company_id' => 2, 'name' => 'Head office', 'city' => null, 'address' => null, 'is_active' => 1],
        ]);
        foreach ([
            [100, 11, '2025-01-01', '2025-12-31', 2025],
            // A fiscal year April 2024 - March 2025: 90 of its 365 days are in 2025.
            [101, 11, '2024-04-01', '2025-03-31', 2025],
            [102, 12, '2025-01-01', '2025-12-31', 2025],
            [103, 11, '2023-01-01', '2023-12-31', 2023],
        ] as [$id, $location, $start, $end, $fy]) {
            DB::table('measurements')->insert([
                'id' => $id, 'location_id' => $location, 'period_start' => $start, 'period_end' => $end,
                'frequency' => 'annually', 'fiscal_year' => $fy, 'fiscal_year_start_month' => 'January', 'created_by' => 1,
            ]);
        }

        // kg CO2e; per-gas columns hold CO2e per gas, as DESNZ factors store them.
        $this->entry(1, 100, 52, 'Scope 1', 10000, 75, ['co2' => 9900, 'ch4' => 50, 'n2o' => 50], null, 4000, 'cubic metres');
        $this->entry(2, 100, 54, 'Scope 1', 5000, 77, [], null, 1850, 'litres', 'Diesel');
        $this->entry(3, 100, 53, 'Scope 1', 4176, 76, [], 'R-410A', 2, 'kg');
        $this->entry(4, 100, 57, 'Scope 2', 40000, 10001, [], null, 100000, 'kWh');
        $this->entry(5, 101, 54, 'Scope 1', 3650, 77, [], null, 1350, 'litres', 'Diesel');
        $this->entry(6, 102, 54, 'Scope 1', 99999, 77, [], null, 1, 'litres', 'Diesel');
        $this->entry(7, 103, 54, 'Scope 1', 88888, 77, [], null, 1, 'litres', 'Diesel');

        // The signed-in test user, so uploaded_by has a row to point at.
        DB::table('users')->insert(['id' => 999, 'name' => 'Test Owner', 'email' => 'owner@example.test', 'password' => 'x']);

        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }

    private function entry(int $id, int $measurement, int $source, string $scope, float $kg, ?int $factor, array $gases = [],
        ?string $gasType = null, ?float $quantity = null, ?string $unit = null, ?string $fuel = null): void
    {
        DB::table('measurement_data')->insert([
            'id' => $id, 'measurement_id' => $measurement, 'emission_source_id' => $source, 'scope' => $scope,
            'field_name' => 'quick_input', 'quantity' => $quantity, 'unit' => $unit, 'fuel_type' => $fuel,
            'calculated_co2e' => $kg, 'emission_factor_id' => $factor,
            'co2_emissions' => $gases['co2'] ?? null, 'ch4_emissions' => $gases['ch4'] ?? null, 'n2o_emissions' => $gases['n2o'] ?? null,
            'gas_type' => $gasType,
        ]);
    }

    private function emissions(int $year = 2025): array
    {
        return app(EadEmissionsService::class)->forLocation(Location::find(11), $year);
    }

    private function completeFacility(array $overrides = []): EadFacility
    {
        return EadFacility::create(array_merge([
            'company_id' => 1, 'location_id' => 11,
            'facility_name' => 'Gulf Metals Mussafah Plant', 'economic_licence_no' => 'CN-1234567',
            'environmental_permit_no' => 'EAD-EP-2024-0099', 'facility_address' => 'Plot 12, M-40, Mussafah',
            'coordinates' => '24.3412, 54.5023', 'description' => 'Metal fabrication workshop with two standby generators.',
            'covered_sector' => 'industry', 'operational_status' => 'operating',
            'business_sector' => 'Industrial Processes', 'primary_activity' => 'Combustion of fuels',
            'products' => [['category' => 'Other', 'process' => 'Steel fabrication', 'actual' => 1200, 'actual_unit' => 't',
                'energy_emissions' => true, 'process_emissions' => false]],
            'methane_occurs' => false,
            'primary_contact' => ['title' => 'Mr', 'first_name' => 'Omar', 'surname' => 'Haddad', 'job_title' => 'HSE Manager',
                'phone' => '+971 2 555 0100', 'email' => 'omar@example.test'],
        ], $overrides));
    }

    private function actAs(bool $owner = true): void
    {
        $user = new class extends User {
            public bool $owner = true;

            public function getActiveCompany()
            {
                return Company::find(1);
            }

            public function isCompanyAdmin($companyId = null)
            {
                return $this->owner;
            }

            public function isAdmin()
            {
                return false;
            }

            public function hasModulePermission($module, $action, $companyId = null)
            {
                return $this->owner || ($module === 'reports' && $action === 'view');
            }
        };
        $user->owner = $owner;
        $user->id = 999;
        $user->name = 'Test Owner';
        $this->actingAs($user);
    }

    private function uploadTemplate(?string $bytes = null): void
    {
        $path = 'ead-templates/1/test.xlsx';
        Storage::disk('local')->put($path, $bytes ?? FakeEadTemplate::bytes());
        EadTemplateUpload::create([
            'company_id' => 1, 'disk' => 'local', 'path' => $path, 'original_name' => 'MRV template v8.xlsx',
            'size_bytes' => 1, 'sha256' => str_repeat('0', 64),
        ]);
    }

    // --- Emissions on EAD's basis --------------------------------------

    public function test_counts_scope_1_co2_and_ch4_for_the_calendar_year_only(): void
    {
        $e = $this->emissions();

        // CO2: gas 9,900 + diesel 5,000 + 90/365 of the fiscal-year diesel 3,650 (= 900).
        $this->assertSame(15.8, $e['co2_tonnes']);
        // CH4: 50 kg CO2e at AR6 (27.9) restated at AR5 (28).
        $this->assertSame(0.0502, $e['ch4_tonnes']);
        $this->assertSame(15.8502, $e['total_tonnes']);
        $this->assertSame('below', $e['status']);
        $this->assertSame(0.1, $e['threshold_percent']);

        // Outside EAD's scope but reported so the figure reconciles with the inventory.
        $this->assertSame(4.176, $e['excluded']['refrigerant_tonnes']);
        $this->assertSame(0.05, $e['excluded']['n2o_tonnes']);
        // Diesel factors have no per-gas split: counted wholly as CO2, and said so.
        $this->assertSame(5.9, $e['unsplit_tonnes']);
        $this->assertTrue($e['prorated']);
    }

    public function test_groups_entries_into_emission_sources_and_source_streams(): void
    {
        $sources = $this->emissions()['sources'];

        $this->assertSame(['Natural Gas', 'Diesel'], array_column($sources, 'name'));
        $this->assertSame(5.9, $sources[1]['total_tonnes']);
        $this->assertCount(1, $sources[1]['streams']);
        $this->assertSame('litres', $sources[1]['streams'][0]['unit']);
        // 1,850 + 1,350 x 90/365.
        $this->assertEqualsWithDelta(2182.8767, $sources[1]['streams'][0]['quantity'], 0.0001);
        // No fuel_type on the gas entry: the stream is named after the source.
        $this->assertSame('Natural Gas', $sources[0]['streams'][0]['fuel']);
    }

    public function test_status_is_above_at_25000_tonnes_and_no_data_for_an_empty_year(): void
    {
        $this->entry(8, 100, 54, 'Scope 1', 25_000_000, 77, [], null, 9_000_000, 'litres', 'Diesel');
        $this->assertSame('above', $this->emissions()['status']);

        $this->assertSame('no_data', $this->emissions(2022)['status']);
    }

    public function test_only_sites_in_abu_dhabi_emirate_are_listed(): void
    {
        $service = app(EadFacilityService::class);

        $this->assertSame([11], $service->abuDhabiLocations(Company::find(1))->pluck('id')->all());
        // No city: falls back to the company's emirate.
        $this->assertSame([21], $service->abuDhabiLocations(Company::find(2))->pluck('id')->all());
    }

    public function test_new_facility_is_prefilled_from_the_company_and_location(): void
    {
        $facility = app(EadFacilityService::class)->facilityFor(Location::find(11));

        $this->assertFalse($facility->exists);
        $this->assertSame('Mussafah plant', $facility->facility_name);
        $this->assertSame('CN-1234567', $facility->economic_licence_no);
        $this->assertSame('Plot 12, M-40, Mussafah, Abu Dhabi', $facility->facility_address);
    }

    // --- Template check and cell writer --------------------------------

    public function test_template_check_accepts_the_layout_and_refuses_other_files(): void
    {
        $this->assertTrue(EadTemplateLayout::inspect(FakeEadTemplate::bytes())['ok']);

        $moved = EadTemplateLayout::inspect(FakeEadTemplate::bytes([FakeEadTemplate::FACILITY => ['C42' => 'Something else']]));
        $this->assertFalse($moved['ok']);
        $this->assertStringContainsString('C42', $moved['errors'][0]);

        $this->assertFalse(EadTemplateLayout::inspect('not a zip at all')['ok']);
    }

    public function test_writer_refuses_to_overwrite_a_formula(): void
    {
        $book = XlsxCellWriter::open(FakeEadTemplate::bytes());

        $this->expectExceptionMessage('holds a formula');
        $book->setString(FakeEadTemplate::STREAMS, 'B10', 'x');
    }

    // --- Filled workbook -------------------------------------------------

    public function test_workbook_fills_identifiers_facility_sheet_and_explanation(): void
    {
        $facility = $this->completeFacility();
        $result = app(EadWorkbookBuilder::class)->build($facility, $this->emissions(), FakeEadTemplate::bytes());
        $book = XlsxCellWriter::open($result['bytes']);

        $id = FakeEadTemplate::IDENTIFIERS;
        $this->assertSame('Gulf Metals LLC', $book->read($id, 'H5'));
        $this->assertSame('Gulf Metals Mussafah Plant', $book->read($id, 'H7'));
        $this->assertSame('EAD-EP-2024-0099', $book->read($id, 'H9'));
        $this->assertSame('24.3412, 54.5023', $book->read($id, 'H11'));
        $this->assertSame('Mr', $book->read($id, 'H30'));
        $this->assertSame('omar@example.test', $book->read($id, 'H36'));
        $this->assertNull($book->read($id, 'H38'));

        $fd = FakeEadTemplate::FACILITY;
        $this->assertSame('Industrial Processes', $book->read($fd, 'K10'));
        $this->assertSame('Other', $book->read($fd, 'D17'));
        $this->assertSame('1200', $book->read($fd, 'K17'));
        $this->assertNull($book->read($fd, 'D18'), 'EAD example product must be cleared');
        $this->assertSame('15.85', $book->read($fd, 'G30'));
        $this->assertStringContainsString('AR5', $book->read($fd, 'C33'));
        $this->assertStringContainsString('refrigerant (HFC) leakage 4.18 tCO2e', $book->read($fd, 'C33'));

        // Sources, largest first, both tied to the single product.
        $this->assertSame('Natural Gas', $book->read($fd, 'D43'));
        $this->assertSame('CO2, CH4', $book->read($fd, 'F43'));
        $this->assertSame('Diesel', $book->read($fd, 'D44'));
        $this->assertSame('CO2', $book->read($fd, 'F44'));
        $this->assertSame('5.9', $book->read($fd, 'G44'));
        $this->assertSame('P01', $book->read($fd, 'E44'));
        $this->assertNull($book->read($fd, 'D45'));

        // Streams point at their source.
        $this->assertSame('S02', $book->read($fd, 'E76'));
        $this->assertSame('2182.88', $book->read($fd, 'G76'));
        $this->assertSame('litres', $book->read($fd, 'H76'));
        $this->assertSame('Fuel combusted', $book->read($fd, 'F76'));
        $this->assertSame('FALSE', $book->read($fd, 'I69'));

        $explanation = $book->read(FakeEadTemplate::GUIDANCE, 'B39');
        $this->assertStringContainsString('below the 25,000 tCO2e Emissions Threshold', $explanation);
        $this->assertStringContainsString('15.85 tCO2e', $explanation);
        $this->assertNull($book->read(FakeEadTemplate::GUIDANCE, 'B43'));
        $this->assertSame([], $result['warnings']);
    }

    public function test_workbook_keeps_everything_else_in_the_template(): void
    {
        $result = app(EadWorkbookBuilder::class)->build($this->completeFacility(), $this->emissions(), FakeEadTemplate::bytes());

        $zip = new ZipArchive();
        $path = tempnam(sys_get_temp_dir(), 'ead-test-');
        file_put_contents($path, $result['bytes']);
        $zip->open($path);
        $facilityXml = $zip->getFromName('xl/worksheets/sheet3.xml');
        $streamsXml = $zip->getFromName('xl/worksheets/sheet4.xml');
        $workbookXml = $zip->getFromName('xl/workbook.xml');
        $zip->close();
        unlink($path);

        $this->assertStringContainsString('<xm:sqref>D17:D26</xm:sqref>', $facilityXml, 'x14 drop-down must survive');
        $this->assertStringContainsString('<mergeCell ref="C33:M35"/>', $facilityXml);
        $this->assertStringContainsString("<f>'2c2_Facility Description'!C75</f>", $streamsXml);
        $this->assertStringContainsString('fullCalcOnLoad="1"', $workbookXml);
    }

    public function test_above_threshold_leaves_the_short_explanation_blank_and_warns(): void
    {
        $this->entry(8, 100, 54, 'Scope 1', 30_000_000, 77, [], null, 11_000_000, 'litres', 'Diesel');

        $result = app(EadWorkbookBuilder::class)->build($this->completeFacility(), $this->emissions(), FakeEadTemplate::bytes());
        $book = XlsxCellWriter::open($result['bytes']);

        $this->assertNull($book->read(FakeEadTemplate::GUIDANCE, 'B39'));
        $this->assertStringContainsString('3d1 to 4J', $result['warnings'][0]);
    }

    public function test_under_construction_and_fully_electric_sites_get_their_own_wording(): void
    {
        $service = app(EadFacilityService::class);

        $building = $this->completeFacility(['operational_status' => 'under_construction']);
        $this->assertStringContainsString('FAQ Q14', $service->thresholdExplanation($building, $this->emissions()));

        $building->update(['operational_status' => 'fully_electric', 'electric_explanation' => 'Chillers and presses run on TAQA grid power.']);
        $text = $service->electricExplanation($building, $this->emissions());
        $this->assertStringStartsWith('Chillers and presses run on TAQA grid power.', $text);
        $this->assertStringContainsString('15.85 tCO2e', $text);
    }

    public function test_typed_explanations_replace_the_generated_ones(): void
    {
        $facility = $this->completeFacility([
            'threshold_explanation' => 'Our own words.',
            'estimate_justification' => 'Metered fuel, supplier invoices.',
        ]);
        $service = app(EadFacilityService::class);

        $this->assertSame('Our own words.', $service->thresholdExplanation($facility, $this->emissions()));
        $this->assertSame('Metered fuel, supplier invoices.', $service->estimateJustification($facility, $this->emissions()));
    }

    // --- Screens (controller called directly, as in Iso14064ReportTest, so
    // the onboarding / subscription middleware does not redirect) ----------

    private function controller(): EadMrvController
    {
        return app(EadMrvController::class);
    }

    private function saveRequest(array $data): Request
    {
        return Request::create('/reports/ead-mrv/11', 'PUT', $data);
    }

    public function test_index_lists_abu_dhabi_sites_with_their_status(): void
    {
        $this->actAs();

        $html = $this->controller()->index(new Request(['year' => 2025]))->render();

        $this->assertStringContainsString('Mussafah plant', $html);
        $this->assertStringNotContainsString('Dubai office', $html);
        $this->assertStringContainsString('Below threshold', $html);
        $this->assertStringContainsString('Not uploaded yet', $html);
    }

    public function test_facility_page_shows_the_emissions_and_checklist(): void
    {
        $this->actAs();

        $html = $this->controller()->edit(new Request(['year' => 2025]), Location::find(11))->render();

        $this->assertStringContainsString('Environmental permit number', $html);
        $this->assertStringContainsString('15.85 t', $html);
        $this->assertStringContainsString('Save facility details', $html);
    }

    public function test_saving_the_facility_details(): void
    {
        $this->actAs();

        $response = $this->controller()->update($this->saveRequest([
            'facility_name' => 'Gulf Metals Mussafah Plant',
            'environmental_permit_no' => 'EAD-EP-1',
            'coordinates' => '24.3412 ,54.5023',
            'operational_status' => 'operating',
            'business_sector' => 'Industrial Processes',
            'primary_activity' => 'Combustion of fuels',
            'methane_occurs' => '0',
            'products' => [
                ['category' => 'Other', 'process' => 'Fabrication', 'energy_emissions' => '1', 'process_emissions' => '0'],
                ['category' => '', 'process' => 'ignored blank row'],
            ],
            'primary_contact' => ['first_name' => 'Omar', 'email' => 'omar@example.test'],
            'alternative_contact' => ['first_name' => '', 'email' => ''],
        ]), Location::find(11));

        $this->assertSame(route('reports.ead.facility', ['location' => 11]), $response->getTargetUrl());

        $facility = EadFacility::where('location_id', 11)->first();
        $this->assertSame('24.3412, 54.5023', $facility->coordinates);
        $this->assertFalse($facility->methane_occurs);
        $this->assertCount(1, $facility->products);
        $this->assertTrue($facility->products[0]['energy_emissions']);
        $this->assertSame(['first_name' => 'Omar', 'email' => 'omar@example.test'], $facility->primary_contact);
        $this->assertNull($facility->alternative_contact);
    }

    public function test_saving_rejects_values_outside_eads_lists(): void
    {
        $this->actAs();

        try {
            $this->controller()->update($this->saveRequest([
                'operational_status' => 'operating',
                'primary_activity' => 'Making things',
            ]), Location::find(11));
            $this->fail('Expected a validation error.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('primary_activity', $e->errors());
        }
    }

    public function test_users_without_location_edit_permission_can_view_but_not_save(): void
    {
        $this->actAs(owner: false);

        $html = $this->controller()->edit(new Request(), Location::find(11))->render();
        $this->assertStringContainsString('editing needs permission to edit locations', $html);

        $this->expectException(HttpException::class);
        $this->controller()->update($this->saveRequest(['operational_status' => 'operating']), Location::find(11));
    }

    public function test_other_companies_and_non_abu_dhabi_sites_are_not_found(): void
    {
        $this->actAs();

        foreach ([21, 12] as $locationId) {
            try {
                $this->controller()->edit(new Request(), Location::find($locationId));
                $this->fail("Location {$locationId} should not be reachable.");
            } catch (HttpException $e) {
                $this->assertSame(404, $e->getStatusCode());
            }
        }
    }

    public function test_uploading_a_template_checks_and_stores_it(): void
    {
        Storage::fake('local');
        $this->actAs();

        $good = Request::create('/reports/ead-mrv/template', 'POST', [], [], [
            'template' => UploadedFile::fake()->createWithContent('MRV template.xlsx', FakeEadTemplate::bytes()),
        ]);
        $this->controller()->uploadTemplate($good);

        $upload = EadTemplateUpload::latestFor(1);
        $this->assertSame('MRV template.xlsx', $upload->original_name);
        Storage::disk('local')->assertExists($upload->path);

        $bad = Request::create('/reports/ead-mrv/template', 'POST', [], [], [
            'template' => UploadedFile::fake()->createWithContent('other.xlsx',
                FakeEadTemplate::bytes([FakeEadTemplate::IDENTIFIERS => ['D9' => 'Something else']])),
        ]);
        $this->controller()->uploadTemplate($bad);

        $this->assertStringContainsString('cell D9', session('errors')->first('template'));
        $this->assertSame(1, EadTemplateUpload::count());
    }

    public function test_download_returns_the_filled_workbook(): void
    {
        Storage::fake('local');
        $this->actAs();
        $this->uploadTemplate();
        $this->completeFacility();
        $this->allowExports();

        $response = $this->controller()->download(new Request(['year' => 2025]), Location::find(11), app(EadWorkbookBuilder::class));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('EAD-MRV-2025-gulf-metals-mussafah-plant.xlsx', $response->headers->get('Content-Disposition'));

        $book = XlsxCellWriter::open($response->getContent());
        $this->assertSame('EAD-EP-2024-0099', $book->read(FakeEadTemplate::IDENTIFIERS, 'H9'));
    }

    public function test_download_without_a_template_explains_what_to_do(): void
    {
        Storage::fake('local');
        $this->actAs();
        $this->allowExports();

        $this->controller()->download(new Request(['year' => 2025]), Location::find(11), app(EadWorkbookBuilder::class));

        $this->assertSame('Upload the blank EAD MRV template first.', session('error'));
    }

    private function allowExports(): void
    {
        $entitlements = $this->mock(PlanEntitlementService::class);
        $entitlements->shouldReceive('canExport')->andReturn(['allowed' => true, 'message' => null]);
    }
}
