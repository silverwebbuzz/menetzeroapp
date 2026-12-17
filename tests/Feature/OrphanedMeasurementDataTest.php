<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * measurement_data left behind by deleted measurements: the cleanup sweep, and
 * the foreign key that stops new ones appearing.
 */
class OrphanedMeasurementDataTest extends TestCase
{
    private const MIGRATION = 'database/migrations/2026_12_17_000002_add_measurement_data_measurement_foreign_key.php';

    protected function setUp(): void
    {
        parent::setUp();

        // Production as it was: no key yet, and orphans already present.
        $this->migration('down');

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        DB::table('companies')->insert(['id' => 1, 'name' => 'Co', 'slug' => 'co', 'email' => 'co@example.test']);
        DB::table('locations')->insert(['id' => 11, 'company_id' => 1, 'name' => 'HQ']);
        DB::table('measurements')->insert([
            'id' => 100, 'location_id' => 11, 'period_start' => '2025-01-01', 'period_end' => '2025-12-31',
            'frequency' => 'annually', 'fiscal_year' => 2025, 'fiscal_year_start_month' => 'January', 'created_by' => 1,
        ]);
        foreach ([[1, 100], [2, 100], [3, 555], [4, 556]] as [$id, $measurementId]) {
            DB::table('measurement_data')->insert([
                'id' => $id, 'measurement_id' => $measurementId, 'emission_source_id' => 57,
                'field_name' => 'quick_input', 'quantity' => 1, 'calculated_co2e' => 1,
            ]);
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }

    private function migration(string $direction): void
    {
        (require base_path(self::MIGRATION))->{$direction}();
    }

    private function ids(): array
    {
        return DB::table('measurement_data')->orderBy('id')->pluck('id')->all();
    }

    public function test_cleanup_reports_orphans_without_deleting_them(): void
    {
        $this->artisan('organisations:cleanup-orphans')
            ->expectsOutputToContain('measurement_data: 2 orphaned row(s) would be removed.')
            ->assertSuccessful();

        $this->assertSame([1, 2, 3, 4], $this->ids());
    }

    public function test_cleanup_with_force_removes_only_orphans(): void
    {
        $this->artisan('organisations:cleanup-orphans', ['--force' => true])
            ->expectsOutputToContain('measurement_data: removed 2 orphaned row(s).')
            ->assertSuccessful();

        $this->assertSame([1, 2], $this->ids());
    }

    public function test_migration_refuses_while_orphans_exist(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('2 measurement_data rows point at deleted measurements');

        $this->migration('up');
    }

    public function test_after_cleanup_the_key_is_added_and_deleting_a_measurement_removes_its_entries(): void
    {
        $this->artisan('organisations:cleanup-orphans', ['--force' => true])->assertSuccessful();
        $this->migration('up');
        $this->migration('up'); // second run is a no-op

        DB::table('measurements')->where('id', 100)->delete();

        $this->assertSame([], $this->ids());
    }

    public function test_the_key_rejects_an_entry_for_a_missing_measurement(): void
    {
        $this->artisan('organisations:cleanup-orphans', ['--force' => true])->assertSuccessful();
        $this->migration('up');

        $this->expectException(\Illuminate\Database\QueryException::class);

        DB::table('measurement_data')->insert([
            'id' => 9, 'measurement_id' => 999, 'emission_source_id' => 57, 'field_name' => 'quick_input',
        ]);
    }
}
