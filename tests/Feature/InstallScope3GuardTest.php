<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * menetzero:install-scope3 --force deletes every Scope 3 entry, so it must
 * refuse on a database that has any.
 */
class InstallScope3GuardTest extends TestCase
{
    private function addScope3Entry(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        DB::table('companies')->insert(['id' => 1, 'name' => 'Co', 'slug' => 'co', 'email' => 'co@example.test']);
        DB::table('locations')->insert(['id' => 11, 'company_id' => 1, 'name' => 'HQ']);
        DB::table('measurements')->insert([
            'id' => 100, 'location_id' => 11, 'period_start' => '2025-01-01', 'period_end' => '2025-12-31',
            'frequency' => 'annually', 'fiscal_year' => 2025, 'fiscal_year_start_month' => 'January', 'created_by' => 1,
        ]);
        DB::table('measurement_data')->insert([
            'id' => 1, 'measurement_id' => 100, 'emission_source_id' => 67, 'scope' => 'Scope 3',
            'field_name' => 'quick_input', 'quantity' => 1, 'calculated_co2e' => 1,
        ]);
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }

    public function test_force_refuses_while_scope3_entries_exist(): void
    {
        $this->addScope3Entry();

        $this->artisan('menetzero:install-scope3', ['--force' => true])
            ->expectsOutputToContain('1 Scope 3 entries exist. This command would delete them. Refusing.')
            ->assertFailed();

        $this->assertSame(1, DB::table('measurement_data')->count());
        $this->assertSame(0, DB::table('emission_sources_master')->where('scope', 'Scope 3')->count());
    }

    public function test_installs_on_a_database_without_scope3_entries(): void
    {
        $this->artisan('menetzero:install-scope3', ['--force' => true])
            ->expectsOutputToContain('Quick-input Scope 3 sources: 15')
            ->assertSuccessful();
    }
}
