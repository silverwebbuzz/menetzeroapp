<?php

namespace Tests\Feature;

use App\Http\Controllers\CompanyReportingSettingsController;
use App\Http\Controllers\Iso14064ReportController;
use App\Models\Company;
use App\Models\CompanyReportingSetting;
use App\Models\User;
use App\Services\Iso14064ReportService;
use App\Services\PlanEntitlementService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The ISO 14064-1 report regroups the GHG Protocol entries into Categories
 * 1-6; it must reconcile with them exactly and add the ISO-only disclosures.
 */
class Iso14064ReportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        DB::table('emission_sources_master')->insert([
            ['id' => 52, 'name' => 'Natural Gas', 'description' => '', 'scope' => 'Scope 1', 'subcategory' => null, 'quick_input_slug' => 'natural-gas', 'is_quick_input' => 1, 'emission_type' => 'combustion'],
            ['id' => 53, 'name' => 'Refrigerants', 'description' => '', 'scope' => 'Scope 1', 'subcategory' => null, 'quick_input_slug' => 'refrigerants', 'is_quick_input' => 1, 'emission_type' => 'fugitive'],
            ['id' => 57, 'name' => 'Electricity', 'description' => '', 'scope' => 'Scope 2', 'subcategory' => null, 'quick_input_slug' => 'electricity', 'is_quick_input' => 1, 'emission_type' => 'electricity'],
            ['id' => 62, 'name' => 'Purchased Goods & Services', 'description' => '', 'scope' => 'Scope 3', 'subcategory' => 'Cat 1 – Purchased Goods & Services', 'quick_input_slug' => 'purchased-goods', 'is_quick_input' => 1, 'emission_type' => 'other'],
            ['id' => 67, 'name' => 'Business Travel', 'description' => '', 'scope' => 'Scope 3', 'subcategory' => 'Cat 6 – Business Travel', 'quick_input_slug' => 'business-travel', 'is_quick_input' => 1, 'emission_type' => 'other'],
            ['id' => 99, 'name' => 'Old misc source', 'description' => '', 'scope' => 'Scope 3', 'subcategory' => null, 'quick_input_slug' => null, 'is_quick_input' => 0, 'emission_type' => 'other'],
        ]);

        $factors = [
            // id, source, unit, standard, reference
            [75, 52, 'cubic metres', 'DEFRA', 'DESNZ 2026 Fuels'],
            [76, 53, 'kg', 'IPCC', 'IPCC AR6 GWP R-410A'],
            [10001, 57, 'kWh', 'UAE', 'DEWA Sustainability Report 2023'],
            [11001, 67, 'passenger.km', 'DEFRA', 'DESNZ Business travel-air'],
            [11100, 62, 'AED', 'Custom', 'EXIOBASE spend intensity'],
        ];
        foreach ($factors as [$id, $source, $unit, $standard, $reference]) {
            DB::table('emission_factors')->insert([
                'id' => $id, 'emission_source_id' => $source, 'factor_value' => 1, 'unit' => $unit, 'region' => 'UAE',
                'is_active' => 1, 'is_default' => 1, 'source_standard' => $standard, 'source_reference' => $reference,
            ]);
        }

        DB::table('companies')->insert([
            ['id' => 1, 'name' => 'Gulf Co', 'slug' => 'gulf', 'email' => 'g@example.test', 'emirate' => 'Abu Dhabi'],
            ['id' => 2, 'name' => 'Other Co', 'slug' => 'other', 'email' => 'o@example.test', 'emirate' => 'Dubai'],
        ]);
        DB::table('locations')->insert([
            ['id' => 11, 'company_id' => 1, 'name' => 'Mussafah plant', 'city' => 'Mussafah'],
            ['id' => 12, 'company_id' => 1, 'name' => 'Dubai office', 'city' => 'Dubai Marina'],
            ['id' => 21, 'company_id' => 2, 'name' => 'Elsewhere', 'city' => 'Dubai'],
        ]);
        foreach ([[100, 11, 2025], [101, 12, 2025], [102, 11, 2024], [200, 21, 2025]] as [$id, $location, $year]) {
            DB::table('measurements')->insert([
                'id' => $id, 'location_id' => $location, 'period_start' => "{$year}-01-01", 'period_end' => "{$year}-12-31",
                'frequency' => 'annually', 'fiscal_year' => $year, 'fiscal_year_start_month' => 'January', 'created_by' => 1,
            ]);
        }

        // kg CO2e. Per-gas columns hold CO2e per gas, as DESNZ factors store them.
        $this->entry(1, 100, 52, 'Scope 1', 2026.33, 75, ['co2' => 2000, 'ch4' => 20, 'n2o' => 6.33]);
        $this->entry(2, 100, 53, 'Scope 1', 4176, 76, [], 'R-410A');
        $this->entry(3, 101, 57, 'Scope 2', 4041, 10001);
        $this->entry(4, 101, 67, 'Scope 3', 272.57, 11001, ['co2' => 271.01, 'ch4' => 0.22, 'n2o' => 1.34]);
        $this->entry(5, 101, 62, 'Scope 3', 1000, 11100);
        // Other year, other company: must not appear.
        $this->entry(6, 102, 52, 'Scope 1', 999999, 75);
        $this->entry(7, 200, 57, 'Scope 2', 888888, 10001);

        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }

    private function entry(int $id, int $measurement, int $source, string $scope, float $kg, ?int $factor, array $gases = [], ?string $gasType = null): void
    {
        DB::table('measurement_data')->insert([
            'id' => $id, 'measurement_id' => $measurement, 'emission_source_id' => $source, 'scope' => $scope,
            'field_name' => 'quick_input', 'quantity' => 1, 'calculated_co2e' => $kg, 'emission_factor_id' => $factor,
            'co2_emissions' => $gases['co2'] ?? null, 'ch4_emissions' => $gases['ch4'] ?? null, 'n2o_emissions' => $gases['n2o'] ?? null,
            'gas_type' => $gasType,
        ]);
    }

    private function build(): array
    {
        return app(Iso14064ReportService::class)->build(Company::find(1), 2025);
    }

    private function completeSettings(array $overrides = []): void
    {
        CompanyReportingSetting::create(array_merge([
            'company_id' => 1, 'fiscal_year' => 2025, 'organisational_boundary' => 'operational_control',
            'consolidation_approach' => 'operational_control', 'gwp_version' => 'AR6', 'base_year' => 2024,
            'scope3_category_policy' => CompanyReportingSetting::defaultScope3Policy(),
            'iso_intended_use' => 'Board and verifier', 'iso_responsible_person' => 'A. Manager, HSE',
            'iso_verification_status' => 'planned', 'iso_verifier' => 'Example Verifier LLC',
            'iso_significance_criteria' => 'Above 1% of total',
        ], $overrides));
    }

    private function actAsCompanyOwner(): void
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
        };
        $user->id = 999;
        $this->actingAs($user);
    }

    public function test_categories_reconcile_with_the_entries_for_that_company_and_year_only(): void
    {
        $report = $this->build();

        $this->assertSame(5, $report['entry_count']);
        $this->assertSame(11.5159, $report['total_tonnes']);
        $this->assertSame(6.2023, $report['categories'][1]['tonnes']);   // gas + refrigerant
        $this->assertSame(4.041, $report['categories'][2]['tonnes']);    // electricity
        $this->assertSame(0.2726, $report['categories'][3]['tonnes']);   // business travel (Scope 3 Cat 6)
        $this->assertSame(1.0, $report['categories'][4]['tonnes']);      // purchased goods (Scope 3 Cat 1)
        $this->assertSame(0.0, $report['categories'][5]['tonnes']);
        $this->assertSame(0.0, $report['categories'][6]['tonnes']);
        $this->assertSame(6.2023, $report['direct_tonnes']);
        $this->assertSame(5.3136, $report['indirect_tonnes']);
    }

    public function test_emissions_are_split_by_gas_only_where_the_split_reconciles(): void
    {
        $this->assertSame([
            'CO₂' => 2.271,
            'CH₄' => 0.0202,
            'N₂O' => 0.0077,
            'HFCs / PFCs' => 4.176,
            'Not split by gas' => 5.041,
        ], $this->build()['gas_totals']);
    }

    public function test_split_that_does_not_add_up_is_not_trusted(): void
    {
        // Gas columns in kg of gas, not CO2e: they sum to far less than the total.
        DB::table('measurement_data')->where('id', 1)->update(['co2_emissions' => 1900, 'ch4_emissions' => 0.2, 'n2o_emissions' => 0.02]);

        $gases = $this->build()['categories'][1]['gases'];

        $this->assertArrayNotHasKey('CO₂', $gases);
        $this->assertSame(2.0263, $gases['Not split by gas']);
    }

    public function test_uncertainty_combines_activity_and_factor_in_quadrature(): void
    {
        $report = $this->build();

        $this->assertSame(5.0, $report['uncertainty']['activity_percent']);
        $this->assertTrue($report['uncertainty']['activity_is_default']);
        $this->assertSame(1.4469, $report['uncertainty']['total_tonnes']);
        $this->assertSame(12.6, $report['uncertainty']['total_percent']);
        $this->assertSame(20.6, $report['categories'][1]['uncertainty_percent']);
        $this->assertNull($report['categories'][5]['uncertainty_percent']);
    }

    public function test_company_activity_uncertainty_replaces_the_default(): void
    {
        $this->completeSettings(['iso_activity_uncertainty_percent' => 20]);

        $report = $this->build();

        $this->assertSame(20.0, $report['uncertainty']['activity_percent']);
        $this->assertFalse($report['uncertainty']['activity_is_default']);
        $this->assertGreaterThan(12.6, $report['uncertainty']['total_percent']);
    }

    public function test_facilities_carry_their_emirate(): void
    {
        $facilities = $this->build()['facilities']->keyBy('name');

        $this->assertSame('Abu Dhabi', $facilities['Mussafah plant']['emirate']);
        $this->assertSame(6.2023, $facilities['Mussafah plant']['direct_tonnes']);
        $this->assertSame('Dubai', $facilities['Dubai office']['emirate']);
        $this->assertSame(4.041, $facilities['Dubai office']['energy_tonnes']);
    }

    public function test_exclusions_list_every_unreported_scope3_category_with_its_reason(): void
    {
        $exclusions = $this->build()['exclusions']->keyBy('source');

        $this->assertCount(13, $exclusions);   // 15 minus Cat 1 and Cat 6, which have data
        $this->assertSame('Within the boundary, but no data recorded for this year', $exclusions['Cat 7 – Employee commuting']['reason']);
        $this->assertSame(3, $exclusions['Cat 7 – Employee commuting']['iso_category']);
        $this->assertSame('Not yet material / no data', $exclusions['Cat 15 – Investments']['reason']);
    }

    public function test_missing_disclosures_are_listed_until_settings_are_complete(): void
    {
        $missing = $this->build()['missing'];
        $this->assertContains('Reporting settings have not been saved for 2025 (boundary, base year, GWP).', $missing);
        $this->assertContains('Verification status is not stated (clause 9.3.1).', $missing);

        $this->completeSettings();

        $report = $this->build();
        $this->assertSame([], $report['missing']);
        $this->assertSame('Verification planned', $report['verification_label']);
    }

    public function test_scope3_entry_without_a_category_goes_to_category_6_and_is_flagged(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        $this->entry(8, 101, 99, 'Scope 3', 500, null);
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        $report = $this->build();

        $this->assertSame(0.5, $report['categories'][6]['tonnes']);
        $this->assertContains('Some Scope 3 entries have no GHG Protocol category and were placed in Category 6.', $report['missing']);
        $this->assertContains('Some entries have no emission factor recorded.', $report['missing']);
    }

    public function test_preview_and_pdf_render(): void
    {
        $this->completeSettings();
        $this->actAsCompanyOwner();

        $html = app(Iso14064ReportController::class)->preview(new Request(['fiscal_year' => 2025]))->render();
        $this->assertStringContainsString('Category 1</strong> — Direct GHG emissions and removals', $html);
        $this->assertStringContainsString('11.52', $html);
        $this->assertStringContainsString('Mussafah plant', $html);

        // Entitlements are mocked only for the export: the page layout reads
        // many of them and is rendered above with the real service.
        $this->mock(PlanEntitlementService::class, function ($mock) {
            $mock->shouldReceive('canExport')->andReturn(['allowed' => true, 'message' => null]);
            $mock->shouldReceive('exportsAreWatermarked')->andReturn(false);
        });

        $response = app(Iso14064ReportController::class)->exportPdf(new Request(['fiscal_year' => 2025]));
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertStringContainsString('iso-14064-1-ghg-report-2025-gulf-co.pdf', $response->headers->get('content-disposition'));
    }

    public function test_pdf_for_a_year_without_data_redirects_instead_of_exporting_an_empty_report(): void
    {
        $this->actAsCompanyOwner();
        $this->mock(PlanEntitlementService::class, function ($mock) {
            $mock->shouldReceive('canExport')->andReturn(['allowed' => true, 'message' => null]);
        });

        $response = app(Iso14064ReportController::class)->exportPdf(new Request(['fiscal_year' => 2019]));

        $this->assertTrue($response->isRedirect());
    }

    public function test_settings_form_saves_the_iso_fields(): void
    {
        $this->actAsCompanyOwner();

        app(CompanyReportingSettingsController::class)->update(Request::create('/settings/reporting', 'POST', [
            'fiscal_year' => 2025, 'organisational_boundary' => 'operational_control',
            'consolidation_approach' => 'operational_control', 'gwp_version' => 'AR6',
            // The form always posts these; empty inputs arrive as null.
            'base_year' => null, 'base_year_rationale' => null, 'recalculation_policy' => null,
            'intensity_denominator_type' => null, 'intensity_denominator_value' => null, 'intensity_denominator_unit' => null,
            'iso_intended_use' => 'Verifier', 'iso_verification_status' => 'limited',
            'iso_activity_uncertainty_percent' => 7.5,
        ]));

        $settings = CompanyReportingSetting::where('company_id', 1)->where('fiscal_year', 2025)->first();
        $this->assertSame('Verifier', $settings->iso_intended_use);
        $this->assertSame('limited', $settings->iso_verification_status);
        $this->assertSame('7.50', $settings->iso_activity_uncertainty_percent);

        $html = app(CompanyReportingSettingsController::class)->edit(new Request(['fiscal_year' => 2025]))->render();
        $this->assertStringContainsString('ISO 14064-1 report (optional)', $html);
    }
}
