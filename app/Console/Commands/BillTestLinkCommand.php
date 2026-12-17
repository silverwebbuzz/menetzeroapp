<?php

namespace App\Console\Commands;

use App\Models\BillTestLink;
use App\Models\BillUpload;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Hands out and withdraws the no-login bill reading test links.
 *
 *   bill-test:link                        list links, their uploads and AI spend
 *   bill-test:link "Client name" --force  create a link and print its URL
 *   bill-test:link --disable=3 --force    switch link 3 off (its uploads stay)
 *
 * Dry run unless --force.
 */
class BillTestLinkCommand extends Command
{
    protected $signature = 'bill-test:link
        {name? : Client the new link is for}
        {--limit= : Uploads allowed per day (default BILL_TEST_DAILY_LIMIT)}
        {--disable= : ID of a link to switch off}
        {--force : Actually create or disable, instead of only reporting}';

    protected $description = 'Create, list or disable /bill_test links for trying AI bill reading';

    public function handle(): int
    {
        if (!config('bills.test.enabled')) {
            $this->warn('BILL_TEST_ENABLED is not true, so every /bill_test link returns 404 until it is set.');
        }

        if ($this->option('disable')) {
            return $this->disable((int) $this->option('disable'));
        }

        if ($this->argument('name')) {
            return $this->create(trim($this->argument('name')));
        }

        return $this->list();
    }

    private function create(string $name): int
    {
        $limit = $this->option('limit') !== null ? max(1, (int) $this->option('limit')) : null;
        $perDay = $limit ?? (int) config('bills.test.daily_limit');

        if (!$this->option('force')) {
            $this->warn('Dry run, nothing created. Re-run with --force to create it.');
            $this->line("Would create a link for \"{$name}\", {$perDay} uploads a day.");

            return self::SUCCESS;
        }

        $link = BillTestLink::create([
            'name' => $name,
            'token' => Str::random(40),
            'daily_limit' => $limit,
        ]);

        $this->info("Link #{$link->id} for \"{$name}\" ({$perDay} uploads a day):");
        $this->line(route('bill-test.index', $link->token));

        return self::SUCCESS;
    }

    private function disable(int $id): int
    {
        $link = BillTestLink::find($id);
        if (!$link) {
            $this->error("No link with ID {$id}.");

            return self::FAILURE;
        }

        if (!$this->option('force')) {
            $this->warn('Dry run, nothing changed. Re-run with --force to disable it.');
            $this->line("Would disable link #{$link->id} \"{$link->name}\". Its {$link->uploads()->count()} uploads are kept.");

            return self::SUCCESS;
        }

        $link->update(['is_active' => false]);
        $this->info("Link #{$link->id} \"{$link->name}\" is disabled. Its uploads are kept.");

        return self::SUCCESS;
    }

    private function list(): int
    {
        $links = BillTestLink::withCount([
            'uploads',
            'uploads as approved_count' => fn ($q) => $q->where('status', BillUpload::STATUS_APPROVED),
        ])->withSum('uploads', 'cost_usd')->orderBy('id')->get();

        if ($links->isEmpty()) {
            $this->line('No links yet. Create one with: php artisan bill-test:link "Client name" --force');

            return self::SUCCESS;
        }

        $this->table(
            ['ID', 'Client', 'Active', 'Uploads', 'Approved', 'AI cost (US$)', 'URL'],
            $links->map(fn (BillTestLink $link) => [
                $link->id,
                $link->name,
                $link->is_active ? 'yes' : 'no',
                $link->uploads_count,
                $link->approved_count,
                number_format((float) $link->uploads_sum_cost_usd, 4),
                route('bill-test.index', $link->token),
            ])->all(),
        );

        return self::SUCCESS;
    }
}
