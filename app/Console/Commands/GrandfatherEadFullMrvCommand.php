<?php

namespace App\Console\Commands;

use App\Models\EadFacility;
use App\Services\Ead\EadFullMrvAccess;
use Illuminate\Console\Command;

/**
 * Grants the Full MRV add-on to every site that saved a full monitoring plan
 * before it became a paid add-on, so work done under the old terms keeps
 * reaching the workbook and approvals already given stay valid.
 *
 *   ead:grandfather-full-mrv                     list what would be granted (last and this year)
 *   ead:grandfather-full-mrv --year=2026 --force grant for 2026
 *
 * Dry run unless --force. Run once, right after deploying the add-on.
 */
class GrandfatherEadFullMrvCommand extends Command
{
    protected $signature = 'ead:grandfather-full-mrv
        {--year=* : Calendar years to grant (default: last year and this year)}
        {--force : Actually grant, instead of only reporting}';

    protected $description = 'Grant Full MRV to sites that saved a full MRV before it became an add-on';

    public function handle(EadFullMrvAccess $access): int
    {
        $years = array_map('intval', $this->option('year') ?: [now()->year - 1, now()->year]);

        $facilities = EadFacility::with(['location', 'company'])->whereNotNull('mrv')->get()
            ->filter(fn (EadFacility $f) => !empty($f->mrv) && $f->location);

        $rows = [];
        foreach ($facilities as $facility) {
            foreach ($years as $year) {
                if ($access->addOnFor($facility->location_id, $year)) {
                    continue;
                }
                $rows[] = [$facility->company?->name, $facility->location->name, $year, $facility->location];
            }
        }

        if ($rows === []) {
            $this->info('Nothing to grant: every saved full MRV already has the add-on for ' . implode(', ', $years) . '.');

            return self::SUCCESS;
        }

        $this->table(['Company', 'Site', 'Year'], array_map(fn ($r) => array_slice($r, 0, 3), $rows));

        if (!$this->option('force')) {
            $this->warn('Dry run, nothing granted. Re-run with --force to grant these ' . count($rows) . '.');

            return self::SUCCESS;
        }

        foreach ($rows as [, , $year, $location]) {
            $access->grant($location, $year, null, 'Granted: full MRV saved before it became an add-on');
        }
        $this->info('Granted ' . count($rows) . '.');

        return self::SUCCESS;
    }
}
