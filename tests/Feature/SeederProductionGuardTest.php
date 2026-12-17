<?php

namespace Tests\Feature;

use App\Models\Admin;
use Database\Seeders\AdminSeeder;
use Database\Seeders\BasicDataSeeder;
use Database\Seeders\ConsultantDemoSeeder;
use Database\Seeders\ConsultantFullDemoSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\FalconHistoricalDataSeeder;
use Database\Seeders\FalconSustainabilityRiskSeeder;
use Database\Seeders\SimpleUaeSeeder;
use Database\Seeders\SitePageSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Nothing that seeds demo data, or overwrites admin-edited data, can run on
 * the live server by accident.
 */
class SeederProductionGuardTest extends TestCase
{
    private function asProduction(): void
    {
        $this->app['env'] = 'production';
    }

    /** Called directly: db:seed itself stops to confirm in production. */
    private function runSeeder(string $class): void
    {
        app($class)->run();
    }

    private function rowCounts(): array
    {
        return collect(['companies', 'consultants', 'locations', 'measurement_data', 'site_pages'])
            ->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])
            ->all();
    }

    public function test_demo_seeders_write_nothing_on_production(): void
    {
        $this->asProduction();
        $before = $this->rowCounts();

        foreach ([
            ConsultantDemoSeeder::class, ConsultantFullDemoSeeder::class, BasicDataSeeder::class,
            SimpleUaeSeeder::class, FalconHistoricalDataSeeder::class, FalconSustainabilityRiskSeeder::class,
            DatabaseSeeder::class,
        ] as $seeder) {
            $this->runSeeder($seeder);
        }

        $this->assertSame($before, $this->rowCounts());
    }

    public function test_reference_seeders_need_an_explicit_opt_in_on_production(): void
    {
        $this->asProduction();

        $this->runSeeder(SitePageSeeder::class);
        $this->assertSame(0, DB::table('site_pages')->count());

        putenv('SEED_IN_PRODUCTION=1');
        try {
            $this->runSeeder(SitePageSeeder::class);
        } finally {
            putenv('SEED_IN_PRODUCTION');
        }
        $this->assertGreaterThan(0, DB::table('site_pages')->count());
    }

    public function test_reference_seeders_still_run_off_production(): void
    {
        $this->runSeeder(SitePageSeeder::class);

        $this->assertGreaterThan(0, DB::table('site_pages')->count());
    }

    public function test_admin_seeder_never_resets_an_existing_password(): void
    {
        $this->runSeeder(AdminSeeder::class);
        Admin::where('email', 'menetzero@gmail.com')->update(['password' => Hash::make('the-real-one-123')]);

        $this->runSeeder(AdminSeeder::class);

        $this->assertTrue(Hash::check('the-real-one-123', Admin::where('email', 'menetzero@gmail.com')->value('password')));
    }

    public function test_admin_seeder_on_production_needs_a_password_from_the_environment(): void
    {
        $this->asProduction();

        $this->runSeeder(AdminSeeder::class);
        $this->assertSame(0, Admin::count());

        putenv('ADMIN_SEED_PASSWORD=a-long-chosen-secret');
        try {
            $this->runSeeder(AdminSeeder::class);
        } finally {
            putenv('ADMIN_SEED_PASSWORD');
        }

        $admin = Admin::where('email', 'menetzero@gmail.com')->first();
        $this->assertTrue(Hash::check('a-long-chosen-secret', $admin->password));
        $this->assertFalse(Hash::check('admin@123456', $admin->password));
    }

    public function test_companies_cleanup_command_is_gone(): void
    {
        $this->assertArrayNotHasKey('companies:cleanup', Artisan::all());
    }
}
