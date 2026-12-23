<?php

namespace App\Services\Ead;

use App\Models\EadFacility;
use App\Models\Location;
use App\Support\Ead\EadReference;
use Carbon\CarbonImmutable;

/**
 * The full monitoring plan (sheets 3d1 to 4J) for a facility at or above
 * 25,000 tCO2e.
 *
 * Two kinds of content, kept apart on purpose:
 *  - facts MENetZero derives from the entries (stream IDs, tonnes, the
 *    possible de-minimis / minor / major class, the calculation formula and
 *    factors, methane figures, invoice-backed streams, uncovered periods),
 *    which the workbook always carries;
 *  - the operator's own statements (tiers and uncertainty, instruments,
 *    procedures, responsibilities, verification, mitigation), which reach the
 *    workbook only once saved. Suggestions prefill the form but are never
 *    written as if the operator had confirmed them.
 */
class EadFullMrvService
{
    public function __construct(
        protected EadEmissionsService $emissions,
    ) {}

    /** Whether a facility's workbook should carry sheets 3d1 to 4J. */
    public static function applies(EadFacility $facility, array $emissions): bool
    {
        return $emissions['status'] === 'above' || !empty($facility->mrv);
    }

    /**
     * Possible class per stream key: the smallest streams that jointly stay
     * under each limit, smallest first. De-minimis streams count towards the
     * minor limit too, the cautious reading of "jointly".
     *
     * @param list<array{key: string, tonnes: float}> $streams
     * @return array<string, string> key => Major | Minor | De minimis
     */
    public static function classify(array $streams, float $totalTonnes): array
    {
        $limit = fn (array $l) => max($l[0], min($l[1] * $totalTonnes, $l[2]));
        $deMinimis = $limit(EadReference::DE_MINIMIS_LIMIT);
        $minor = $limit(EadReference::MINOR_LIMIT);

        usort($streams, fn ($a, $b) => $a['tonnes'] <=> $b['tonnes']);

        $classes = [];
        $sum = 0.0;
        foreach ($streams as $stream) {
            $sum += $stream['tonnes'];
            $classes[$stream['key']] = match (true) {
                $sum < $deMinimis => 'De minimis',
                $sum < $minor => 'Minor',
                default => 'Major',
            };
        }

        return $classes;
    }

    /** "±7.5%" for a tier, or null. */
    public static function permittedUncertainty(mixed $tier): ?string
    {
        $value = EadReference::TIER_UNCERTAINTY[(int) $tier] ?? null;

        return $value === null ? null : '±' . rtrim(rtrim(number_format($value, 1), '0'), '.') . '%';
    }

    /**
     * Everything the page and the workbook need for one facility and year.
     */
    public function forFacility(EadFacility $facility, Location $location, array $emissions): array
    {
        $plan = EadStreamPlan::for($emissions);
        $classes = self::classify($plan['streams'], (float) $emissions['total_tonnes']);
        $details = $this->streamDetails($location, $emissions['year']);
        $saved = $facility->mrv ?? [];
        $savedStreams = $saved['streams'] ?? [];

        $streams = [];
        foreach ($plan['streams'] as $stream) {
            $detail = $details[$stream['key']] ?? $this->emptyDetail();
            $settings = $savedStreams[$stream['key']] ?? [];
            $possible = $classes[$stream['key']] ?? 'Major';

            $streams[] = $stream + [
                'possible_category' => $possible,
                'category' => $settings['category'] ?? $possible,
                'tier' => $settings['tier'] ?? null,
                'uncertainty' => $settings['uncertainty'] ?? null,
                'stream_type' => $settings['stream_type'] ?? null,
                'accuracy_source' => $settings['accuracy_source'] ?? null,
                'data_source' => $settings['data_source'] ?? ($detail['bill_entries'] > 0 ? 'Supplier invoices' : null),
                'saved' => isset($savedStreams[$stream['key']]),
                'suggested' => [
                    'tier' => $possible === 'Minor' ? 1 : null,
                    'stream_type' => $this->isCommercialFuel($stream['fuel']) ? 'Commercial standard fuels' : null,
                    'accuracy_source' => $detail['bill_entries'] > 0 ? 'Supplier invoices' : null,
                ],
                'factors' => array_values($detail['factors']),
                'entries' => $detail['entries'],
                'bill_entries' => $detail['bill_entries'],
                'gaps' => $this->uncoveredPeriods($detail, $emissions['year']),
            ];
        }

        $byKey = array_column($streams, null, 'key');

        return [
            'plan' => $plan,
            'streams' => $streams,
            'stream_ids' => array_column($streams, 'id', 'key'),
            'saved' => $saved,
            'is_saved' => !empty($saved),
            'calculation_description' => $saved['calculation_description'] ?? $this->calculationDescription($streams, $emissions),
            'methane' => $this->methaneFacts($facility, $emissions, $plan),
            'suggestions' => [
                'instruments' => $this->suggestedInstruments($streams),
                'data_gaps' => $this->suggestedGaps($streams),
                'roles' => $this->suggestedRoles($facility),
                'verification' => $this->suggestedVerification($emissions['year']),
                'qa_equipment' => $this->suggestedEquipmentQa($streams),
                'qa_validation' => $this->suggestedValidation(),
                'mitigation_other' => 'N/A',
            ],
            'by_key' => $byKey,
        ];
    }

    /**
     * Required items for a facility at or above the threshold, added to the
     * facility checklist (and so to "details missing" on the consultant board).
     */
    public function checklistItems(EadFacility $facility, array $emissions): array
    {
        $saved = $facility->mrv ?? [];
        $plan = EadStreamPlan::for($emissions);
        $classes = self::classify($plan['streams'], (float) $emissions['total_tonnes']);

        $tiered = true;
        $instrumented = true;
        $streamKeysWithInstrument = array_column($saved['instruments'] ?? [], 'stream_key');
        foreach ($plan['streams'] as $stream) {
            $settings = $saved['streams'][$stream['key']] ?? [];
            $category = $settings['category'] ?? $classes[$stream['key']] ?? 'Major';
            if ($category === 'De minimis') {
                continue;
            }
            if (empty($settings['tier']) || (!isset($settings['uncertainty']) && $category === 'Major')) {
                $tiered = false;
            }
            if (!in_array($stream['key'], $streamKeysWithInstrument, true)) {
                $instrumented = false;
            }
        }

        $procedure = fn (string $key) => filled($saved[$key]['title'] ?? null) && filled($saved[$key]['description'] ?? null);

        return [
            ['Full MRV: tier and uncertainty for each major and minor source stream (3d1)', $plan['streams'] !== [] && $tiered, true],
            ['Full MRV: a measuring instrument or invoice record for each major and minor stream (3d2)', $plan['streams'] !== [] && $instrumented, true],
            ['Full MRV: how the data are verified (4h)', filled($saved['verification'] ?? null), true],
            ['Full MRV: who is responsible for monitoring and reporting (4I)', ($saved['roles'] ?? []) !== [], true],
            ['Full MRV: QA of measuring equipment and data validation procedures (4I)', $procedure('qa_equipment') && $procedure('qa_validation'), true],
            ['Full MRV: mitigation measures, or N/A (4J)', ($saved['measures'] ?? []) !== [] || filled($saved['mitigation_other'] ?? null), false],
        ];
    }

    // --- Facts from the entries -------------------------------------------

    /** Per stream key: factors used, entry counts, and the invoice periods that cover the year. */
    private function streamDetails(Location $location, int $year): array
    {
        $details = [];
        foreach ($this->emissions->countedEntries($location, $year) as $entry) {
            if ($entry['co2_kg'] + $entry['ch4_kg'] <= 0) {
                continue;
            }
            $row = $entry['row'];
            [$source, $fuel, $unit] = EadEmissionsService::streamParts($row);
            $key = EadStreamPlan::key($source, $fuel, $unit);
            $details[$key] ??= $this->emptyDetail();
            $detail = &$details[$key];

            $detail['entries']++;
            $extra = is_array($row->additional_data) ? $row->additional_data : [];
            $isBill = ($extra['import_source'] ?? null) === 'bill_upload';
            if ($isBill) {
                $detail['bill_entries']++;
            }

            $period = $isBill ? $this->emissions->periodOf($row) : null;
            if ($period) {
                $detail['periods'][] = $period;
            } else {
                $detail['all_periods_known'] = false;
            }

            $factor = $this->factorOf($row);
            if ($factor) {
                $detail['factors'][$factor] = $factor;
            }
            unset($detail);
        }

        return $details;
    }

    private function emptyDetail(): array
    {
        return ['entries' => 0, 'bill_entries' => 0, 'periods' => [], 'all_periods_known' => true, 'factors' => []];
    }

    private function factorOf($row): ?string
    {
        if ((float) $row->supplier_emission_factor > 0) {
            return rtrim(rtrim(number_format((float) $row->supplier_emission_factor, 6, '.', ''), '0'), '.')
                . ' kg CO2e per ' . ($row->unit ?: 'unit') . ' (supplier-specific factor)';
        }

        $factor = $row->emissionFactor;
        if (!$factor || $factor->factor_value === null) {
            return null;
        }

        $reference = $this->emissions->referenceOf($row);

        return rtrim(rtrim(number_format((float) $factor->factor_value, 6, '.', ''), '0'), '.')
            . ' kg CO2e per ' . ($factor->unit ?: 'unit') . ($reference ? " ({$reference})" : '');
    }

    /**
     * Stretches of the year no invoice covers, for streams recorded entirely
     * from invoices with printed periods. A stream with typed annual totals
     * has no periods to compare, so it is not checked.
     *
     * @return list<array{from: string, until: string, days: int}>
     */
    private function uncoveredPeriods(array $detail, int $year): array
    {
        if ($detail['periods'] === [] || !$detail['all_periods_known']) {
            return [];
        }

        $yearStart = CarbonImmutable::create($year, 1, 1);
        $yearEnd = CarbonImmutable::create($year, 12, 31);
        $periods = $detail['periods'];
        usort($periods, fn ($a, $b) => $a[0] <=> $b[0]);

        $gaps = [];
        $cursor = $yearStart;
        foreach ($periods as [$start, $end]) {
            if ($start->greaterThan($cursor)) {
                $gaps[] = [$cursor, $start->subDay()->min($yearEnd)];
            }
            if ($end->addDay()->greaterThan($cursor)) {
                $cursor = $end->addDay();
            }
            if ($cursor->greaterThan($yearEnd)) {
                break;
            }
        }
        // While the year is still running, the months after the last invoice
        // are not billed yet rather than missing.
        if ($cursor->lessThanOrEqualTo($yearEnd) && now()->greaterThan($yearEnd->endOfDay())) {
            $gaps[] = [$cursor, $yearEnd];
        }

        // A few days between monthly invoices is normal billing, not a gap.
        return array_values(array_filter(array_map(fn ($gap) => [
            'from' => $gap[0]->toDateString(),
            'until' => $gap[1]->toDateString(),
            'days' => (int) $gap[0]->diffInDays($gap[1]) + 1,
        ], array_filter($gaps, fn ($g) => $g[0]->lessThanOrEqualTo($g[1]))), fn ($g) => $g['days'] >= 7));
    }

    private function isCommercialFuel(string $fuel): bool
    {
        $fuel = mb_strtolower($fuel);
        foreach (EadReference::COMMERCIAL_FUEL_WORDS as $word) {
            if (str_contains($fuel, $word)) {
                return true;
            }
        }

        return false;
    }

    private function calculationDescription(array $streams, array $emissions): string
    {
        $lines = [
            'Emissions of each source stream are calculated as: Emissions (t CO2e) = Activity data × Emission factor × Oxidation factor / 1000, '
            . 'with activity data in the unit shown below, the emission factor in kg CO2e per unit, and an oxidation factor of 1 (100 %), as the Technical Guidance allows.',
            "Activity data are the fuel quantities used at the facility in calendar year {$emissions['year']}, taken from supplier invoices and operator records. "
            . 'Where an emission factor gives CO2 and CH4 separately, CH4 is converted at the AR5 GWP of ' . (int) EadReference::CH4_GWP_AR5
            . ' and also reported in sheet 3g. N2O and refrigerant gases are outside the scope of this report and are excluded.',
            '',
        ];

        foreach ($streams as $stream) {
            $quantity = $stream['quantity'] !== null ? number_format($stream['quantity'], 2) . ' ' . $stream['unit'] : 'quantity not recorded';
            $factors = $stream['factors'] !== [] ? implode('; ', $stream['factors']) : 'factor not recorded';
            $lines[] = "{$stream['id']} {$stream['description']}: {$quantity}; factor {$factors}; "
                . number_format($stream['tonnes'], 2) . ' t CO2e.';
        }

        if (($emissions['factor_references'] ?? []) !== []) {
            $lines[] = '';
            $lines[] = 'Sources of calculation factors: ' . implode('; ', $emissions['factor_references']) . '.';
        }

        return implode("\n", $lines);
    }

    /** Sheet 3g (a) and (b): what can be stated from the entries. */
    private function methaneFacts(EadFacility $facility, array $emissions, array $plan): array
    {
        if ($facility->methane_occurs !== true) {
            return ['volume' => 'N/A', 'co2e' => 'N/A', 'estimation_source' => null, 'key_sources' => null, 'procedure' => null];
        }

        $ch4 = (float) $emissions['ch4_tonnes'];
        $withCh4 = array_values(array_filter($plan['sources'], fn ($s) => $s['ch4_tonnes'] > 0));

        return [
            'volume' => $ch4 > 0
                ? number_format($ch4 / EadReference::CH4_GWP_AR5, 4) . ' t CH4 from fuel combustion (calculated)'
                : 'No methane quantified from the recorded fuels. Describe any vented or fugitive methane below.',
            'co2e' => $ch4 > 0 ? number_format($ch4, 2) . ' t CO2e (AR5 GWP ' . (int) EadReference::CH4_GWP_AR5 . ', 100-year)' : 'N/A',
            'estimation_source' => $ch4 > 0
                ? 'Fuel quantities × CH4 emission factors from ' . (implode('; ', $emissions['factor_references'] ?? []) ?: 'published default factors')
                    . ', converted to CO2e at AR5 GWP ' . (int) EadReference::CH4_GWP_AR5 . '.'
                : null,
            'key_sources' => $withCh4 !== []
                ? 'Incomplete combustion of fuel in: ' . implode('; ', array_map(fn ($s) => "{$s['id']} {$s['name']} (" . number_format($s['ch4_tonnes'], 2) . ' t CO2e)', $withCh4)) . '.'
                : null,
            'procedure' => $ch4 > 0
                ? 'Calculated from the recorded fuel quantities using published CH4 emission factors; not measured directly.'
                : null,
        ];
    }

    // --- Suggestions (prefill only, never written unsaved) ------------------

    private function suggestedInstruments(array $streams): array
    {
        $rows = [];
        foreach ($streams as $stream) {
            if ($stream['bill_entries'] > 0 && $stream['category'] !== 'De minimis') {
                $rows[] = [
                    'stream_key' => $stream['key'],
                    'type' => 'Supplier invoices (quantity from the supplier\'s dispensing or fiscal meter)',
                    'location' => 'Supplier',
                    'unit' => $stream['unit'],
                ];
            }
        }

        return array_slice($rows, 0, EadReference::MAX_INSTRUMENTS);
    }

    private function suggestedGaps(array $streams): array
    {
        $rows = [];
        foreach ($streams as $stream) {
            foreach ($stream['gaps'] as $gap) {
                $rows[] = [
                    'stream_key' => $stream['key'],
                    'from' => $gap['from'],
                    'until' => $gap['until'],
                    'description' => "No invoice covers this period ({$gap['days']} days).",
                ];
            }
        }

        return array_slice($rows, 0, EadReference::MAX_DATA_GAPS);
    }

    private function suggestedRoles(EadFacility $facility): array
    {
        $title = trim((string) (($facility->primary_contact ?? [])['job_title'] ?? ''));

        return $title === '' ? [] : [[
            'title' => $title,
            'responsibilities' => 'Overall responsibility for monitoring and reporting; collects fuel invoices and records; reviews the annual report before submission; contact point for EAD.',
        ]];
    }

    private function suggestedVerification(int $year): string
    {
        return "Self-verification by the operator for {$year}. For each source stream in sheet 2c2, the annual quantity is reconciled with the supplier invoices "
            . 'and records kept in the evidence pack; emission factors are checked against the published sources listed in sheet 3d2; '
            . 'the facility total is checked against the sum of the emission sources in sheet 2c2 and compared with the previous year. '
            . 'Third-party verification is voluntary until 2027.';
    }

    private function suggestedEquipmentQa(array $streams): array
    {
        $invoiced = array_filter($streams, fn ($s) => $s['bill_entries'] > 0);

        return [
            'title' => 'QA of fuel quantity measurement',
            'description' => $invoiced !== []
                ? "Fuel quantities are taken from supplier invoices; the supplier's meters are calibrated and maintained by the supplier.\n"
                    . "The responsible person checks each invoice against delivery notes or receipts before it is recorded.\n"
                    . 'Any own meters are calibrated at the intervals in the manufacturer\'s specification and the certificates kept.'
                : "Own meters are calibrated at the intervals in the manufacturer's specification and the certificates kept.\n"
                    . "The responsible person checks readings for completeness each month.\n"
                    . 'A meter found out of tolerance is replaced or recalibrated and the affected period is estimated and recorded as a data gap.',
        ];
    }

    private function suggestedValidation(): array
    {
        return [
            'title' => 'Annual review and validation of emissions data',
            'description' => "Before submission, the responsible person checks that every month of the year is covered for each source stream, compares quantities with the previous year and with purchase records, and checks emission factors against the published source.\n"
                . 'Errors are corrected within 30 days of being found. Invoices, records and the evidence pack are kept for at least five years.',
            'records' => 'MENetZero (entries with attached invoices) and the downloaded evidence pack',
        ];
    }
}
