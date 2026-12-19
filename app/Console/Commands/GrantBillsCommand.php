<?php

namespace App\Console\Commands;

use App\Models\BillTopUp;
use App\Models\Company;
use App\Services\Bills\BillAllowance;
use Illuminate\Console\Command;

/**
 * Shows a company's bill allowance, or adds bills to it without a payment:
 * a deal agreed by sales, goodwill, or a top-up whose payment went through
 * but was not applied.
 *
 *   bills:grant 42                         show company 42's allowance
 *   bills:grant 42 200 --note="Q1 deal" --force
 *
 * The bills last until the company's current term ends, like a bought pack.
 * Dry run unless --force.
 */
class GrantBillsCommand extends Command
{
    protected $signature = 'bills:grant
        {company : Company ID}
        {bills? : How many bills to add}
        {--note= : Why, kept with the grant}
        {--force : Actually add them, instead of only reporting}';

    protected $description = 'Show or add to a company\'s AI bill reading allowance';

    public function handle(BillAllowance $allowances): int
    {
        $company = Company::find($this->argument('company'));
        if (!$company) {
            $this->error('No company with that ID.');

            return self::FAILURE;
        }

        $allowance = $allowances->forCompany($company);
        $this->table(['Company', 'Package', 'Included', 'Top-ups', 'Used', 'Left', 'Term ends'], [[
            $company->name,
            $allowance['plan_code'],
            $allowance['unlimited'] ? 'unlimited' : $allowance['included'],
            $allowance['top_up'],
            $allowance['used'],
            $allowance['unlimited'] ? '–' : $allowance['remaining'],
            $allowance['term_end']?->format('Y-m-d') ?? ($allowance['per_term'] ? '–' : 'no term (Free)'),
        ]]);

        $bills = (int) $this->argument('bills');
        if ($bills <= 0) {
            return self::SUCCESS;
        }

        if ($allowance['unlimited']) {
            $this->info('This package is unlimited; nothing to add.');

            return self::SUCCESS;
        }

        $expires = $allowance['term_end'];
        $until = $expires ? 'until ' . $expires->format('Y-m-d') : 'with no end date (the company has no paid term)';

        if (!$this->option('force')) {
            $this->warn('Dry run, nothing added. Re-run with --force to add them.');
            $this->line("Would add {$bills} bills to {$company->name}, {$until}.");

            return self::SUCCESS;
        }

        BillTopUp::create([
            'company_id' => $company->id,
            'bills' => $bills,
            'amount' => 0,
            'currency' => 'AED',
            'expires_at' => $expires,
            'note' => mb_substr('Granted: ' . ($this->option('note') ?: 'no reason given'), 0, 255),
        ]);

        $this->info("Added {$bills} bills to {$company->name}, {$until}.");

        return self::SUCCESS;
    }
}
