<?php

namespace Tests\Feature;

use App\Http\Controllers\QuickInputController;
use App\Models\Company;
use App\Models\EmissionFactor;
use App\Models\EmissionSourceMaster;
use App\Models\Measurement;
use App\Services\EnvironmentalDashboardService;
use App\Services\EsgPerformanceCardService;
use App\Services\GhgReportService;
use App\Services\IfrsS2ReportService;
use App\Services\SasbIndexService;
use App\Support\NavigationMap;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Location-based and market-based Scope 2 each cover all purchased energy, and
 * the ESG screens that read them.
 */
class Scope2DualReportingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        DB::table('emission_sources_master')->insert([
            'id' => 57, 'name' => 'Electricity', 'description' => '', 'scope' => 'Scope 2',
            'quick_input_slug' => 'electricity', 'is_quick_input' => 1, 'emission_type' => 'electricity',
        ]);
        DB::table('emission_factors')->insert([
            'id' => 1, 'emission_source_id' => 57, 'factor_value' => '0.4', 'unit' => 'kWh', 'region' => 'Dubai',
            'is_active' => 1, 'is_default' => 1, 'source_standard' => 'UAE', 'source_reference' => 'Test grid',
        ]);
        DB::table('companies')->insert(['id' => 1, 'name' => 'Gulf Co', 'slug' => 'gulf', 'email' => 'g@example.test', 'emirate' => 'Dubai']);
        DB::table('locations')->insert([
            ['id' => 11, 'company_id' => 1, 'name' => 'Office', 'city' => 'Dubai'],
            ['id' => 12, 'company_id' => 1, 'name' => 'Factory', 'city' => 'Dubai'],
        ]);
        foreach ([[100, 11, 40000], [101, 12, 320000]] as [$id, $location, $kg]) {
            DB::table('measurements')->insert([
                'id' => $id, 'location_id' => $location, 'period_start' => '2026-01-01', 'period_end' => '2026-12-31',
                'frequency' => 'annually', 'fiscal_year' => 2026, 'fiscal_year_start_month' => 'January', 'created_by' => 1,
                'scope_2_co2e' => $kg, 'total_co2e' => $kg,
            ]);
        }
        $this->entry(100, 100000, 40000, 'location', null);
        // 20% renewable: 1,000,000 kWh x 0.4 x 80%.
        $this->entry(101, 1000000, 320000, 'market', 0.32);
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }

    private function entry(int $measurement, float $kwh, float $kg, string $method, ?float $supplier, ?int $factor = 1): void
    {
        DB::table('measurement_data')->insert([
            'measurement_id' => $measurement, 'emission_source_id' => 57, 'scope' => 'Scope 2', 'field_name' => 'quick_input',
            'quantity' => $kwh, 'unit' => 'kWh', 'calculated_co2e' => $kg, 'emission_factor_id' => $factor,
            'scope2_method' => $method, 'supplier_emission_factor' => $supplier,
        ]);
    }

    public function test_both_totals_cover_every_site(): void
    {
        $ghg = app(IfrsS2ReportService::class)->build(Company::find(1), 2026)['ghg'];

        $this->assertSame(440.0, $ghg['scope2_location_tonnes']);
        $this->assertSame(360.0, $ghg['scope2_market_tonnes']);
        $this->assertSame($ghg['scope_tonnes']['Scope 2'], $ghg['scope2_market_tonnes']);
    }

    public function test_fully_renewable_entry_still_counts_at_grid_average_in_the_location_total(): void
    {
        $this->entry(100, 50000, 0, 'market', 0.0);
        $split = app(GhgReportService::class)->buildScope2Split(Measurement::find(100));

        $this->assertSame(60.0, $split['location_tonnes']);
        $this->assertSame(40.0, $split['market_tonnes']);
    }

    public function test_market_entry_without_a_usable_grid_factor_keeps_its_saved_figure(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        $this->entry(100, 50000, 15000, 'market', 0.3, null);
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        $this->assertSame(55.0, app(GhgReportService::class)->buildScope2Split(Measurement::find(100))['location_tonnes']);
    }

    public function test_renewable_share_lowers_the_calculation_down_to_zero(): void
    {
        $calculate = function (array $input): float {
            $method = new \ReflectionMethod(QuickInputController::class, 'resolveCo2eCalculation');

            return (float) $method->invoke(
                app(QuickInputController::class),
                new Request($input),
                EmissionSourceMaster::find(57),
                1000.0,
                'kWh',
                EmissionFactor::find(1)
            )['co2e'];
        };

        $this->assertSame(320.0, $calculate(['scope2_method' => 'market', 'renewable_percent' => 20]));
        $this->assertSame(0.0, $calculate(['scope2_method' => 'market', 'renewable_percent' => 100]));
        $this->assertSame(0.0, $calculate(['scope2_method' => 'market', 'supplier_emission_factor' => '0']));
        $this->assertSame(400.0, $calculate(['scope2_method' => 'market']));
        $this->assertSame(400.0, $calculate(['scope2_method' => 'location', 'renewable_percent' => 100]));
    }

    public function test_sasb_uses_the_full_scope_2_and_the_transition_plan(): void
    {
        DB::table('company_disclosures')->insert([
            'company_id' => 1, 'fiscal_year' => 2026, 'framework' => 'ifrs_s2', 'section' => 'strategy',
            'content' => json_encode(['transition_plan_summary' => 'Solar by 2028']),
        ]);
        $sasb = app(SasbIndexService::class);

        $sasb->saveSector(1, 2026, 'IF-RE');
        $this->assertSame('440', collect($sasb->build(Company::find(1), 2026)['metrics'])->firstWhere('label', 'Scope 2 GHG emissions')['value']);

        $sasb->saveSector(1, 2026, 'TR-MT');
        $this->assertSame('Solar by 2028', collect($sasb->build(Company::find(1), 2026)['metrics'])->firstWhere('code', 'TR-MT-110a.2')['value']);
    }

    public function test_pathway_plots_only_the_scopes_the_target_covers(): void
    {
        DB::table('reduction_targets')->insert([
            'company_id' => 1, 'name' => 'Cut 1 and 2', 'target_type' => 'absolute', 'scope_coverage' => 'scope12',
            'base_year' => 2026, 'target_year' => 2031, 'baseline_tco2e' => 360, 'target_tco2e' => 250, 'status' => 'active',
        ]);
        $trend = ['labels' => ['2026'], 'values' => [1000.0], 'scope1' => [0.0], 'scope2' => [360.0], 'scope3' => [640.0]];
        $build = fn () => app(EsgPerformanceCardService::class)->build(Company::find(1), 2026, $trend)['pathway']['actual'];

        $this->assertSame([2026 => 360.0], $build());

        DB::table('reduction_targets')->update(['scope_coverage' => 'scope123']);
        $this->assertSame([2026 => 1000.0], $build());
    }

    public function test_environmental_summary_names_the_scope_2_method_it_shows(): void
    {
        $tile = function (): string {
            $env = app(EnvironmentalDashboardService::class)->build(Company::find(1), 2026);
            $html = view('environmental.index', ['company' => Company::find(1), 'fiscalYear' => 2026, 'env' => $env])->renderSections()['content'];

            return preg_replace('/\s+/', ' ', strip_tags($html));
        };

        $this->assertStringContainsString('Scope 2 (market) 360.0', $tile());
        $this->assertStringContainsString('location-based 440.0', $tile());

        DB::table('measurement_data')->update(['scope2_method' => 'location', 'supplier_emission_factor' => null]);
        $this->assertStringContainsString('Scope 2 (location) 360.0', $tile());
        $this->assertStringNotContainsString('location-based', $tile());
    }

    public function test_methodology_names_the_scope_2_method_behind_the_total(): void
    {
        $scopes = fn (int $id) => app(GhgReportService::class)->build(Measurement::find($id))['methodology']['scopes'];

        $this->assertStringContainsString('location-based method for electricity', $scopes(100));
        $this->assertStringContainsString('market-based method', $scopes(101));
        $this->assertStringContainsString('location-based Scope 2 is 400.00', $scopes(101));

        $s2 = app(IfrsS2ReportService::class)->build(Company::find(1), 2026)['methodology']['scopes'];
        $this->assertStringContainsString('location-based Scope 2 is 440.00', $s2);
    }

    public function test_every_menu_item_points_at_a_real_route(): void
    {
        $items = collect(config('navigation.groups'))->pluck('items')->flatten(1)->merge(config('navigation.footer.items', []));

        $this->assertSame([], $items->pluck('route')->reject(fn ($name) => Route::has($name))->values()->all());
    }

    public function test_only_people_sections_of_gri_open_the_social_tab(): void
    {
        $active = function (string $section): ?string {
            $request = Request::create(route('disclosures.gri.sections.edit', ['section' => $section], false));
            app('router')->getRoutes()->match($request);
            $current = new \ReflectionProperty(app('router'), 'current');
            $current->setValue(app('router'), app('router')->getRoutes()->match($request));

            return NavigationMap::tabs(array_fill_keys(['admin', 'always', 'bill_upload', 'billing', 'company', 'consultants', 'disclosures', 'locations', 'quick_input', 'reports', 'team'], true))['active'];
        };

        $this->assertSame('social', $active('social_hr'));
        $this->assertSame('social', $active('health_safety'));
        $this->assertSame('reports', $active('energy'));
    }
}
