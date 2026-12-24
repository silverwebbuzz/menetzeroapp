<?php

namespace Tests\Feature;

use App\Http\Controllers\EadMrvController;
use App\Models\Company;
use App\Models\EadFacility;
use App\Models\Location;
use App\Models\User;
use App\Services\Ead\EadApprovalService;
use App\Services\Ead\EadEmissionsService;
use App\Services\Ead\EadFacilityService;
use App\Services\Ead\EadFullMrvService;
use App\Services\Ead\EadWorkbookBuilder;
use App\Support\Ead\EadTemplateLayout;
use App\Support\Ead\XlsxCellWriter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\FakeEadTemplate as T;
use Tests\TestCase;

/**
 * Sheets 3d1 to 4J for a facility at or above 25,000 tCO2e: what MENetZero
 * derives from the entries, what only the operator can state, and that EAD's
 * illustrative rows never survive into a filled workbook.
 */
class EadFullMrvTest extends TestCase
{
    private const GAS_KEY = 'natural gas|natural gas|cubic metres';
    private const DIESEL_KEY = 'diesel|diesel|litres';

    protected function setUp(): void
    {
        parent::setUp();

        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        DB::table('emission_sources_master')->insert([
            ['id' => 52, 'name' => 'Natural Gas', 'description' => '', 'scope' => 'Scope 1', 'subcategory' => null, 'quick_input_slug' => 'natural-gas', 'is_quick_input' => 1, 'emission_type' => 'combustion'],
            ['id' => 54, 'name' => 'Diesel', 'description' => '', 'scope' => 'Scope 1', 'subcategory' => null, 'quick_input_slug' => 'diesel', 'is_quick_input' => 1, 'emission_type' => 'combustion'],
        ]);
        DB::table('emission_factors')->insert([
            ['id' => 75, 'emission_source_id' => 52, 'factor_value' => 2.0216, 'unit' => 'cubic metres', 'region' => 'UAE', 'is_active' => 1, 'is_default' => 1,
                'source_standard' => 'DEFRA', 'source_reference' => 'DESNZ 2025 natural gas', 'gwp_version' => 'AR6'],
            ['id' => 77, 'emission_source_id' => 54, 'factor_value' => 2.68, 'unit' => 'litres', 'region' => 'UAE', 'is_active' => 1, 'is_default' => 1,
                'source_standard' => 'DEFRA', 'source_reference' => 'DESNZ 2025 diesel', 'gwp_version' => null],
        ]);
        DB::table('companies')->insert(['id' => 1, 'name' => 'Ruwais Cement LLC', 'slug' => 'rc', 'email' => 'rc@example.test', 'emirate' => 'Abu Dhabi', 'company_type' => 'client']);
        DB::table('locations')->insert(['id' => 11, 'company_id' => 1, 'name' => 'Ruwais kiln', 'city' => 'Ruwais', 'is_active' => 1]);
        DB::table('measurements')->insert([
            'id' => 100, 'location_id' => 11, 'period_start' => '2026-01-01', 'period_end' => '2026-12-31',
            'frequency' => 'annually', 'fiscal_year' => 2026, 'fiscal_year_start_month' => 'January', 'created_by' => 1,
        ]);

        // About 29,950 t from gas (major) and 3,000 t of invoiced diesel (minor), with July-September missing.
        DB::table('measurement_data')->insert([
            'id' => 1, 'measurement_id' => 100, 'emission_source_id' => 52, 'scope' => 'Scope 1', 'field_name' => 'quick_input',
            'quantity' => 14814000, 'unit' => 'cubic metres', 'calculated_co2e' => 30000000, 'emission_factor_id' => 75,
            'co2_emissions' => 29900000, 'ch4_emissions' => 50000, 'n2o_emissions' => 50000, 'entry_date' => '2026-12-31',
        ]);
        foreach ([[2, '2026-01-01', '2026-03-31'], [3, '2026-04-01', '2026-06-30'], [4, '2026-10-01', '2026-12-31']] as [$id, $from, $to]) {
            DB::table('measurement_data')->insert([
                'id' => $id, 'measurement_id' => 100, 'emission_source_id' => 54, 'scope' => 'Scope 1', 'field_name' => 'quick_input',
                'quantity' => 373134, 'unit' => 'litres', 'fuel_type' => 'Diesel', 'calculated_co2e' => 1000000, 'emission_factor_id' => 77,
                'entry_date' => $to,
                'additional_data' => json_encode(['import_source' => 'bill_upload', 'period_start' => $from, 'period_end' => $to]),
            ]);
        }

        DB::table('users')->insert(['id' => 999, 'name' => 'Owner', 'email' => 'owner@example.test', 'password' => 'x']);

        // These tests are about what the full MRV writes, so the site holds the
        // add-on; EadFullMrvAddOnTest covers what happens without it.
        DB::table('ead_full_mrv_addons')->insert(['company_id' => 1, 'location_id' => 11, 'year' => 2026, 'source' => 'admin_grant', 'created_at' => now(), 'updated_at' => now()]);

        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }

    private function facility(array $mrv = null): EadFacility
    {
        return EadFacility::create([
            'company_id' => 1, 'location_id' => 11, 'facility_name' => 'Ruwais Cement Kiln 1', 'operational_status' => 'operating',
            'methane_occurs' => true,
            'primary_contact' => ['first_name' => 'Mona', 'surname' => 'Saeed', 'job_title' => 'HSE Manager', 'email' => 'mona@example.test'],
            'mrv' => $mrv,
        ]);
    }

    private function emissions(): array
    {
        return app(EadEmissionsService::class)->forLocation(Location::find(11), 2026);
    }

    private function mrvFor(EadFacility $facility): array
    {
        return app(EadFullMrvService::class)->forFacility($facility->setRelation('location', Location::find(11)), Location::find(11), $this->emissions());
    }

    private function build(EadFacility $facility, ?string $template = null): array
    {
        $result = app(EadWorkbookBuilder::class)->build($facility->setRelation('location', Location::find(11)), $this->emissions(), $template ?? T::bytes());

        return [XlsxCellWriter::open($result['bytes']), $result['warnings']];
    }

    private function savedMrv(): array
    {
        return [
            'streams' => [
                self::GAS_KEY => ['category' => 'Major', 'tier' => 2, 'uncertainty' => 1.8, 'stream_type' => 'Commercial standard fuels', 'accuracy_source' => 'Supplier meter (fiscal / custody transfer)', 'data_source' => 'Supplier invoices'],
                self::DIESEL_KEY => ['category' => 'Minor', 'tier' => 1, 'stream_type' => 'Commercial standard fuels', 'accuracy_source' => 'Supplier invoices'],
            ],
            'instruments' => [
                ['stream_key' => self::GAS_KEY, 'type' => 'ADNOC Gas fiscal meter', 'location' => 'Gas receiving station', 'unit' => 'Sm3/h', 'range_lower' => 0, 'range_upper' => 5000, 'uncertainty' => 1.5],
                ['stream_key' => 'retired|boiler|kg', 'type' => 'Old weighbridge'],
            ],
            'verification' => 'Self-verification against supplier invoices.',
            'data_gaps' => [['stream_key' => self::DIESEL_KEY, 'from' => '2026-07-01', 'until' => '2026-09-30', 'description' => 'Invoices for Q3 lost.', 'tonnes' => 1000, 'source' => 'Average of other quarters']],
            'roles' => [['title' => 'HSE Manager', 'responsibilities' => 'Owns the MRV report.']],
            'qa_equipment' => ['title' => 'Meter QA', 'description' => "Line one.\nLine two.\nLine three.\nLine four.", 'responsible' => 'Maintenance', 'records' => 'CMMS'],
            'qa_validation' => ['title' => 'Annual review', 'description' => 'Checked each January.'],
            'measures' => [['description' => 'Kiln burner upgrade', 'category' => 'Emission Reduction', 'scope' => 1, 'gas' => 'CO₂', 'start_year' => 2025, 'status' => 'Implemented', 'reporting_reduction' => 420, 'methodology' => 'Before and after fuel use', 'verification' => 'Internally verified']],
            'mitigation_other' => 'N/A',
            'saved_at' => '2027-01-05T10:00:00+00:00',
        ];
    }

    private function actAs(): void
    {
        $user = new class extends User {
            public function getActiveCompany()
            {
                return Company::find(1);
            }

            public function isCompanyAdmin($companyId = null)
            {
                return true;
            }

            public function isAdmin()
            {
                return false;
            }

            public function hasModulePermission($module, $action, $companyId = null)
            {
                return true;
            }
        };
        $user->id = 999;
        $user->name = 'Owner';
        $this->actingAs($user);
    }

    // --- Derived facts ----------------------------------------------------

    public function test_classification_follows_eads_joint_limits(): void
    {
        $streams = [['key' => 'a', 'tonnes' => 300.0], ['key' => 'b', 'tonnes' => 600.0], ['key' => 'c', 'tonnes' => 3000.0], ['key' => 'd', 'tonnes' => 36100.0]];
        $this->assertSame(['a' => 'De minimis', 'b' => 'De minimis', 'c' => 'Minor', 'd' => 'Major'], EadFullMrvService::classify($streams, 40000));

        // Large facility: 2 % and 10 % are capped at 20 kt and 100 kt.
        $streams = [['key' => 'a', 'tonnes' => 19000.0], ['key' => 'b', 'tonnes' => 80000.0], ['key' => 'c', 'tonnes' => 1901000.0]];
        $this->assertSame(['a' => 'De minimis', 'b' => 'Minor', 'c' => 'Major'], EadFullMrvService::classify($streams, 2000000));

        $this->assertSame('±7.5%', EadFullMrvService::permittedUncertainty(1));
        $this->assertSame('±1.5%', EadFullMrvService::permittedUncertainty('4'));
        $this->assertNull(EadFullMrvService::permittedUncertainty(null));
    }

    public function test_streams_factors_invoice_gaps_and_suggestions(): void
    {
        $mrv = $this->mrvFor($this->facility());

        $this->assertSame(['F01', 'F02'], array_column($mrv['streams'], 'id'));
        [$gas, $diesel] = $mrv['streams'];
        $this->assertSame(self::GAS_KEY, $gas['key']);
        $this->assertSame('Major', $gas['possible_category']);
        $this->assertSame('Minor', $diesel['possible_category']);
        $this->assertSame(3, $diesel['bill_entries']);
        $this->assertSame('Supplier invoices', $diesel['data_source']);
        $this->assertNull($gas['data_source']);
        $this->assertSame(1, $diesel['suggested']['tier']);
        $this->assertSame('Commercial standard fuels', $gas['suggested']['stream_type']);

        // July to September is not covered by any diesel invoice.
        $this->assertSame([['from' => '2026-07-01', 'until' => '2026-09-30', 'days' => 92]], $diesel['gaps']);
        $this->assertSame([], $gas['gaps']);
        $this->assertSame(self::DIESEL_KEY, $mrv['suggestions']['data_gaps'][0]['stream_key']);
        $this->assertSame([self::DIESEL_KEY], array_column($mrv['suggestions']['instruments'], 'stream_key'));
        $this->assertSame('HSE Manager', $mrv['suggestions']['roles'][0]['title']);

        $this->assertStringContainsString('F01 Natural Gas combusted on site: 14,814,000.00 cubic metres; factor 2.0216 kg CO2e per cubic metres (DEFRA – DESNZ 2025 natural gas)', $mrv['calculation_description']);
        $this->assertStringContainsString('F02 Diesel combusted on site', $mrv['calculation_description']);
        $this->assertStringContainsString('AR5 GWP of 28', $mrv['calculation_description']);

        $this->assertStringContainsString('t CH4 from fuel combustion', $mrv['methane']['volume']);
        $this->assertStringContainsString('50.18 t CO2e', $mrv['methane']['co2e']);
        $this->assertStringContainsString('S01 Natural Gas', $mrv['methane']['key_sources']);
    }

    public function test_months_after_the_last_invoice_are_a_gap_only_once_the_year_is_over(): void
    {
        DB::table('measurement_data')->where('id', 4)->delete();

        $facility = $this->facility();

        $this->travelTo('2026-12-20');
        $diesel = $this->mrvFor($facility)['streams'][1];
        $this->assertSame([], $diesel['gaps']);

        $this->travelTo('2027-01-10');
        $diesel = $this->mrvFor($facility)['streams'][1];
        $this->assertSame([['from' => '2026-07-01', 'until' => '2026-12-31', 'days' => 184]], $diesel['gaps']);
    }

    public function test_checklist_asks_for_the_operators_statements_until_saved(): void
    {
        $facility = $this->facility();
        $items = collect(app(EadFacilityService::class)->checklist($facility, $this->emissions(), null))
            ->filter(fn ($i) => str_starts_with($i['label'], 'Full MRV'));
        $this->assertCount(6, $items);
        $this->assertSame(0, $items->where('done', true)->count());

        $facility->update(['mrv' => $this->savedMrv()]);
        $items = collect(app(EadFullMrvService::class)->checklistItems($facility, $this->emissions()));
        // The diesel stream has no instrument saved; everything else is complete.
        $this->assertSame([true, false, true, true, true, true], $items->pluck(1)->all());
    }

    // --- The workbook -----------------------------------------------------

    public function test_saved_full_mrv_fills_every_sheet_and_clears_eads_examples(): void
    {
        [$book, $warnings] = $this->build($this->facility($this->savedMrv()));

        // 3d1
        $this->assertSame('Natural Gas combusted on site', $book->read(T::STREAMS, 'C10'));
        $this->assertSame('Major', $book->read(T::STREAMS, 'F10'));
        $this->assertSame('Minor', $book->read(T::STREAMS, 'G11'));
        $this->assertNull($book->read(T::STREAMS, 'H10'));
        $this->assertTrue($book->isFormula(T::STREAMS, 'B10'));
        $this->assertSame('2', $book->read(T::STREAMS, 'C41'));
        $this->assertSame('0.018', $book->read(T::STREAMS, 'E41'));
        $this->assertSame('Supplier meter (fiscal / custody transfer)', $book->read(T::STREAMS, 'G41'));
        $this->assertSame('±5%', $book->read(T::STREAMS, 'H41'));
        $this->assertNull($book->read(T::STREAMS, 'I41'));
        $this->assertSame('1', $book->read(T::STREAMS, 'C42'));
        $this->assertNull($book->read(T::STREAMS, 'E42'));

        // 3d2
        $this->assertStringContainsString('Emissions of each source stream are calculated as', $book->read(T::CALCULATION, 'B10'));
        $this->assertSame('F01', $book->read(T::CALCULATION, 'B25'));
        $this->assertSame('Natural Gas', $book->read(T::CALCULATION, 'C25'));
        $this->assertSame('Supplier invoices', $book->read(T::CALCULATION, 'F25'));
        $this->assertTrue($book->isFormula(T::CALCULATION, 'D25'));
        $this->assertSame('Diesel', $book->read(T::CALCULATION, 'C26'));
        $this->assertNull($book->read(T::CALCULATION, 'B60'));
        $this->assertNull($book->read(T::CALCULATION, 'K60'));
        $this->assertSame('MI01', $book->read(T::CALCULATION, 'B93'));
        $this->assertSame('F01', $book->read(T::CALCULATION, 'C93'));
        $this->assertSame('ADNOC Gas fiscal meter', $book->read(T::CALCULATION, 'D93'));
        $this->assertSame('1.5', $book->read(T::CALCULATION, 'J93'));
        $this->assertNull($book->read(T::CALCULATION, 'M93'));
        $this->assertSame('MI02', $book->read(T::CALCULATION, 'B95'));
        $this->assertNull($book->read(T::CALCULATION, 'D95'));
        $this->assertSame('MI03', $book->read(T::CALCULATION, 'B97'));

        // 3e1, 3e2, 3f
        $this->assertNull($book->read(T::MEASURED, 'D9'));
        $this->assertNull($book->read(T::MEASURED, 'E9'));
        $this->assertNull($book->read(T::MEASURED, 'C40'));
        $this->assertTrue($book->isFormula(T::MEASURED, 'C9'));
        $this->assertStringStartsWith('Not applicable. No emissions', $book->read(T::MEASUREMENT, 'B9'));
        $this->assertNull($book->read(T::MEASUREMENT, 'C23'));
        $this->assertSame('MI1', $book->read(T::MEASUREMENT, 'B23'));
        $this->assertStringStartsWith('Not applicable. No fall-back', $book->read(T::FALLBACK, 'B9'));
        $this->assertSame('Not applicable.', $book->read(T::FALLBACK, 'B21'));

        // 3g
        $this->assertStringContainsString('t CH4 from fuel combustion', $book->read(T::METHANE, 'E9'));
        $this->assertStringContainsString('AR5 GWP 28', $book->read(T::METHANE, 'E10'));

        // 4h
        $this->assertSame('Self-verification against supplier invoices.', $book->read(T::VERIFICATION, 'C7'));
        $this->assertSame('F02', $book->read(T::VERIFICATION, 'C20'));
        $this->assertSame('01/07/2026', $book->read(T::VERIFICATION, 'D20'));
        $this->assertSame('1000', $book->read(T::VERIFICATION, 'H20'));

        // 4I
        $this->assertSame('HSE Manager', $book->read(T::MANAGEMENT, 'C7'));
        $this->assertSame('Owns the MRV report.', $book->read(T::MANAGEMENT, 'F7'));
        $this->assertNull($book->read(T::MANAGEMENT, 'M7'));
        $this->assertSame('Meter QA', $book->read(T::MANAGEMENT, 'E17'));
        $this->assertNull($book->read(T::MANAGEMENT, 'M17'));
        $this->assertSame('Line one.', $book->read(T::MANAGEMENT, 'E20'));
        $this->assertSame('Line three. Line four.', $book->read(T::MANAGEMENT, 'E22'));
        $this->assertSame('Maintenance', $book->read(T::MANAGEMENT, 'E23'));
        $this->assertSame('CMMS', $book->read(T::MANAGEMENT, 'E24'));
        $this->assertSame('Annual review', $book->read(T::MANAGEMENT, 'E28'));
        $this->assertNull($book->read(T::MANAGEMENT, 'E29'));
        $this->assertSame('Checked each January.', $book->read(T::MANAGEMENT, 'E31'));

        // 4J
        $this->assertSame('Kiln burner upgrade', $book->read(T::MITIGATION, 'C7'));
        $this->assertSame('1', $book->read(T::MITIGATION, 'E7'));
        $this->assertSame('420', $book->read(T::MITIGATION, 'J7'));
        $this->assertSame('N/A', $book->read(T::MITIGATION, 'C17'));

        $this->assertNotEmpty(array_filter($warnings, fn ($w) => str_contains($w, 'Old weighbridge')));
        $this->assertEmpty(array_filter($warnings, fn ($w) => str_contains($w, 'no tier saved')));
    }

    public function test_unsaved_facility_above_threshold_gets_only_facts_and_no_examples(): void
    {
        [$book, $warnings] = $this->build($this->facility());

        $this->assertStringContainsString('Sheets 3d1 to 4J carry only what MENetZero calculates', $warnings[0]);
        $this->assertStringContainsString('no tier saved for F01, F02', implode(' ', $warnings));

        $this->assertSame('Major', $book->read(T::STREAMS, 'G10'));
        $this->assertNull($book->read(T::STREAMS, 'C41'));
        $this->assertNull($book->read(T::STREAMS, 'G41'));
        $this->assertNull($book->read(T::MANAGEMENT, 'C7'));
        $this->assertNull($book->read(T::MANAGEMENT, 'E17'));
        $this->assertNull($book->read(T::VERIFICATION, 'C7'));
        $this->assertNull($book->read(T::CALCULATION, 'D93'));
        // Facts are still there.
        $this->assertSame('Supplier invoices', $book->read(T::CALCULATION, 'F26'));
        $this->assertStringContainsString('F02 Diesel', $book->read(T::CALCULATION, 'B10'));
    }

    public function test_below_threshold_without_a_saved_plan_leaves_the_full_sheets_alone(): void
    {
        DB::table('measurement_data')->where('id', 1)->update(['calculated_co2e' => 1000, 'co2_emissions' => 1000, 'ch4_emissions' => 0, 'n2o_emissions' => 0]);
        [$book] = $this->build($this->facility());

        $this->assertSame('Raw meal; Cement clinker; Kiln Input based', $book->read(T::STREAMS, 'C10'));
        $this->assertSame('HSEQ deputy head of unit', $book->read(T::MANAGEMENT, 'C7'));
    }

    public function test_a_template_with_different_later_sheets_still_gets_the_short_declaration(): void
    {
        $template = T::bytes([T::MANAGEMENT => ['C6' => 'Something else']]);
        $check = EadTemplateLayout::inspect($template);
        $this->assertTrue($check['ok']);
        $this->assertFalse($check['full_ok']);

        [$book, $warnings] = $this->build($this->facility($this->savedMrv()), $template);
        $this->assertStringContainsString('Sheets 3d1 to 4J were left as supplied', implode(' ', $warnings));
        $this->assertSame('Raw meal; Cement clinker; Kiln Input based', $book->read(T::STREAMS, 'C10'));
        $this->assertSame('Ruwais Cement Kiln 1', $book->read(T::IDENTIFIERS, 'H7'));
    }

    // --- Saving -----------------------------------------------------------

    public function test_saving_keeps_streams_by_key_drops_empty_rows_and_follows_the_generated_text(): void
    {
        $facility = $this->facility(['streams' => ['retired|boiler|kg' => ['tier' => 3]]]);
        $this->actAs();
        $generated = $this->mrvFor($facility->replicate()->fill(['mrv' => null]))['calculation_description'];

        app(EadMrvController::class)->updateMrv(Request::create('/', 'PUT', [
            'year' => 2026,
            'streams' => [
                ['key' => self::GAS_KEY, 'category' => 'Major', 'tier' => 3, 'uncertainty' => '2.1', 'stream_type' => 'Commercial standard fuels'],
                ['key' => self::DIESEL_KEY, 'category' => 'Minor', 'tier' => '', 'uncertainty' => ''],
            ],
            'calculation_description' => $generated,
            'instruments' => [['stream_key' => self::GAS_KEY, 'type' => 'Fiscal meter'], ['stream_key' => '', 'type' => '']],
            'roles' => [['title' => 'Plant manager', 'responsibilities' => 'Signs off'], ['title' => '']],
            'qa_validation' => ['title' => 'Review', 'description' => 'Yearly.'],
            'measures' => [['description' => '']],
        ]), Location::find(11));

        $mrv = $facility->fresh()->mrv;
        $this->assertSame(['tier' => 3], $mrv['streams']['retired|boiler|kg']);
        $this->assertSame(['category' => 'Major', 'tier' => 3, 'uncertainty' => 2.1, 'stream_type' => 'Commercial standard fuels'], $mrv['streams'][self::GAS_KEY]);
        $this->assertSame(['category' => 'Minor'], $mrv['streams'][self::DIESEL_KEY]);
        $this->assertArrayNotHasKey('calculation_description', $mrv);
        $this->assertCount(1, $mrv['instruments']);
        $this->assertSame([['title' => 'Plant manager', 'responsibilities' => 'Signs off']], $mrv['roles']);
        $this->assertArrayNotHasKey('measures', $mrv);
        $this->assertArrayHasKey('saved_at', $mrv);
        $this->assertSame('Full MRV saved.', session('success'));

        app(EadMrvController::class)->updateMrv(Request::create('/', 'PUT', [
            'year' => 2026, 'calculation_description' => "Our own description.\r\nWith detail.",
        ]), Location::find(11));
        $this->assertSame("Our own description.\nWith detail.", $facility->fresh()->mrv['calculation_description']);
    }

    public function test_saving_refuses_a_stream_that_is_not_in_the_report(): void
    {
        $this->facility();
        $this->actAs();

        $this->expectException(ValidationException::class);
        app(EadMrvController::class)->updateMrv(Request::create('/', 'PUT', [
            'year' => 2026, 'streams' => [['key' => 'made|up|kg', 'tier' => 1]],
        ]), Location::find(11));
    }

    public function test_saving_the_plan_puts_an_existing_approval_out_of_date_but_an_empty_plan_does_not(): void
    {
        $facility = $this->facility();
        $approvals = app(EadApprovalService::class);
        $before = $approvals->dataHash($facility, $this->emissions(), null);

        $facility->update(['mrv' => []]);
        $this->assertSame($before, $approvals->dataHash($facility->fresh(), $this->emissions(), null));

        $facility->update(['mrv' => $this->savedMrv()]);
        $this->assertNotSame($before, $approvals->dataHash($facility->fresh(), $this->emissions(), null));
    }

    public function test_page_shows_streams_suggestions_and_checklist(): void
    {
        $this->facility();
        $this->actAs();

        $html = app(EadMrvController::class)->mrv(new Request(['year' => 2026]), Location::find(11))->render();

        $this->assertStringContainsString('F01 · Natural Gas combusted on site', $html);
        $this->assertStringContainsString('(3 from invoices)', $html);
        $this->assertStringContainsString('Not saved yet', $html);
        $this->assertStringContainsString('value="2026-07-01"', $html);
        $this->assertStringContainsString('Supplier invoices (quantity from the supplier&#039;s dispensing or fiscal meter)', $html);
        $this->assertStringContainsString('tier and uncertainty for each major and minor source stream', $html);
        $this->assertStringContainsString('Save full MRV', $html);

        $facilityPage = app(EadMrvController::class)->edit(new Request(['year' => 2026]), Location::find(11))->render();
        $this->assertStringContainsString('Full MRV (3d1–4J)', $facilityPage);
    }

    public function test_page_needs_the_facility_saved_first(): void
    {
        $this->actAs();
        $response = app(EadMrvController::class)->mrv(new Request(['year' => 2026]), Location::find(11));

        $this->assertSame(route('reports.ead.facility', ['location' => 11, 'year' => 2026]), $response->getTargetUrl());
    }
}
