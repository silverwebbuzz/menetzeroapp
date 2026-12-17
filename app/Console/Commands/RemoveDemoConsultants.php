<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Removes the 50 fake consultants ConsultantDemoSeeder creates.
 *
 * They were seeded onto production as approved (six of them featured), so the
 * public directory listed 50 made-up firms, and every one shares the password
 * printed in the seeder -- a working login for anyone who has read the code.
 *
 * Matched by the reserved @menetzero.demo domain only. Deleting a consultant
 * cascades to its orders, documents, intro requests and public inquiries, so a
 * demo account that has an order (money) or an agency workspace is skipped and
 * listed instead of guessed at. Dry run unless --force.
 */
class RemoveDemoConsultants extends Command
{
    private const DEMO_DOMAIN = '@menetzero.demo';

    /** Tables whose rows go with the consultant (ON DELETE CASCADE). */
    private const CASCADES = [
        'consultant_documents',
        'consultant_intro_requests',
        'consultant_public_inquiries',
    ];

    protected $signature = 'consultants:remove-demo {--force : Actually delete, instead of only reporting}';

    protected $description = 'Find (and optionally remove) the seeded @menetzero.demo consultant accounts';

    public function handle(): int
    {
        $force = (bool) $this->option('force');
        if (!$force) {
            $this->warn('Dry run — nothing will be deleted. Re-run with --force to apply.');
        }

        $demo = DB::table('consultants')
            ->where('email', 'like', '%' . self::DEMO_DOMAIN)
            ->get(['id', 'name', 'email', 'agency_company_id', 'login_count', 'last_login_at']);

        if ($demo->isEmpty()) {
            $this->info('No @menetzero.demo consultants found.');

            return self::SUCCESS;
        }

        $withOrders = DB::table('consultant_orders')->whereIn('consultant_id', $demo->pluck('id'))
            ->distinct()->pluck('consultant_id')->all();

        [$keep, $remove] = $demo->partition(
            fn ($c) => in_array($c->id, $withOrders) || $c->agency_company_id !== null
        );

        if ($keep->isNotEmpty()) {
            $this->warn("{$keep->count()} demo account(s) have orders or an agency workspace and are left alone:");
            $this->table(['ID', 'Email', 'Agency company'], $keep->map(fn ($c) => [$c->id, $c->email, $c->agency_company_id ?? '—'])->all());
        }

        $ids = $remove->pluck('id');
        $this->info(($force ? 'Removing' : 'Would remove') . " {$ids->count()} demo consultant(s).");

        foreach (self::CASCADES as $table) {
            $count = DB::table($table)->whereIn('consultant_id', $ids)->count();
            if ($count > 0) {
                $this->line("  {$table}: {$count} row(s) go with them.");
            }
        }

        $used = $remove->filter(fn ($c) => (int) $c->login_count > 0);
        if ($used->isNotEmpty()) {
            $this->line("  {$used->count()} of them have been logged into (last: " . $used->max('last_login_at') . ').');
        }

        if (!$force || $ids->isEmpty()) {
            return self::SUCCESS;
        }

        DB::transaction(function () use ($ids) {
            // Admin assignments keep their history; only the link is cleared
            // (the foreign key is SET NULL, done explicitly for clarity).
            DB::table('admin_package_assignments')->whereIn('consultant_id', $ids)->update(['consultant_id' => null]);
            DB::table('consultants')->whereIn('id', $ids)->delete();
        });

        $this->info("Done — {$ids->count()} demo consultant(s) removed.");

        return self::SUCCESS;
    }
}
