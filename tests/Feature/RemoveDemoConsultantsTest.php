<?php

namespace Tests\Feature;

use Database\Seeders\ConsultantDemoSeeder;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The seeded @menetzero.demo consultants: removable in one command, without
 * touching real consultants or demo accounts that have real orders.
 */
class RemoveDemoConsultantsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ConsultantDemoSeeder::class);

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        DB::table('consultants')->insert([
            'id' => 900, 'name' => 'Real Person', 'email' => 'real@consultancy.ae', 'company_name' => 'Real LLC',
        ]);
        $demoWithOrder = DB::table('consultants')->where('email', 'consultant-demo-1@menetzero.demo')->value('id');
        $demoWithInquiry = DB::table('consultants')->where('email', 'consultant-demo-2@menetzero.demo')->value('id');
        DB::table('consultant_orders')->insert(['id' => 1, 'company_id' => 1, 'consultant_id' => $demoWithOrder]);
        DB::table('consultant_public_inquiries')->insert([
            'id' => 1, 'consultant_id' => $demoWithInquiry,
            'requester_name' => 'A', 'requester_email' => 'a@example.test', 'requester_phone' => '1',
        ]);
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }

    private function demoCount(): int
    {
        return DB::table('consultants')->where('email', 'like', '%@menetzero.demo')->count();
    }

    public function test_dry_run_reports_without_deleting(): void
    {
        $this->assertSame(50, $this->demoCount());

        $this->artisan('consultants:remove-demo')
            ->expectsOutputToContain('Would remove 49 demo consultant(s).')
            ->expectsOutputToContain('consultant_public_inquiries: 1 row(s) go with them.')
            ->assertSuccessful();

        $this->assertSame(50, $this->demoCount());
    }

    public function test_force_removes_demo_accounts_but_not_real_ones_or_those_with_orders(): void
    {
        $this->artisan('consultants:remove-demo', ['--force' => true])
            ->expectsOutputToContain('Done — 49 demo consultant(s) removed.')
            ->assertSuccessful();

        $this->assertSame(['consultant-demo-1@menetzero.demo'],
            DB::table('consultants')->where('email', 'like', '%@menetzero.demo')->pluck('email')->all());
        $this->assertTrue(DB::table('consultants')->where('id', 900)->exists());
        $this->assertSame(1, DB::table('consultant_orders')->count());
        $this->assertSame(0, DB::table('consultant_public_inquiries')->count());
    }

    public function test_seeder_refuses_in_production(): void
    {
        DB::table('consultants')->where('email', 'like', '%@menetzero.demo')->delete();
        $this->app['env'] = 'production';

        // Called directly: db:seed itself stops to confirm in production.
        app(ConsultantDemoSeeder::class)->run();

        $this->assertSame(0, $this->demoCount());
    }
}
