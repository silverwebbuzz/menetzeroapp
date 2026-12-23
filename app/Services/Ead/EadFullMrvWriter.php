<?php

namespace App\Services\Ead;

use App\Models\EadFacility;
use App\Support\Ead\EadReference;
use App\Support\Ead\EadTemplateLayout;
use App\Support\Ead\XlsxCellWriter;

/**
 * Writes sheets 3d1 to 4J of EAD's workbook from EadFullMrvService.
 *
 * Every table is cleared first: EAD ships illustrative rows ("Raw meal;
 * Cement clinker", MI01 "Rotary meter", "HSEQ deputy head of unit" ...) and
 * an "Illustrative" marker next to them, none of which may reach EAD as the
 * operator's data. Formula cells (the stream IDs that point back to 2c2, the
 * activity lookups in 3d2) are never touched; clear() skips them.
 *
 * Measurement-based (CEMS) and fall-back approaches are not offered: MENetZero
 * only holds calculated entries, so 3e1/3e2 say so and 3f carries the
 * operator's text or "Not applicable".
 */
class EadFullMrvWriter
{
    private const MI_FIRST_ROW = 93;

    /** @var string[] */
    private array $warnings = [];

    /**
     * @param array<string, string> $sheets code => tab name
     * @return string[] warnings
     */
    public function fill(XlsxCellWriter $book, array $sheets, EadFacility $facility, array $emissions, array $mrv): array
    {
        $this->warnings = [];
        $saved = $mrv['saved'];

        $this->fillClassification($book, $sheets[EadTemplateLayout::STREAMS], $mrv['streams']);
        $this->fillCalculation($book, $sheets[EadTemplateLayout::CALCULATION], $mrv, $saved['instruments'] ?? []);
        $this->fillMeasured($book, $sheets[EadTemplateLayout::MEASURED], $sheets[EadTemplateLayout::MEASUREMENT]);
        $this->fillFallback($book, $sheets[EadTemplateLayout::FALLBACK], $saved);
        $this->fillMethane($book, $sheets[EadTemplateLayout::METHANE], $mrv['methane'], $saved['methane'] ?? []);
        $this->fillVerification($book, $sheets[EadTemplateLayout::VERIFICATION], $saved, $mrv['stream_ids']);
        $this->fillManagement($book, $sheets[EadTemplateLayout::MANAGEMENT], $saved);
        $this->fillMitigation($book, $sheets[EadTemplateLayout::MITIGATION], $saved);

        if (empty($saved)) {
            $this->warnings[] = 'Sheets 3d1 to 4J carry only what MENetZero calculates. Tiers, instruments, procedures and responsibilities are blank until saved on the Full MRV page.';
        }
        $untiered = array_filter($mrv['streams'], fn ($s) => $s['category'] !== 'De minimis' && empty($s['tier']));
        if ($untiered !== []) {
            $this->warnings[] = 'Sheet 3d1: no tier saved for ' . implode(', ', array_column($untiered, 'id')) . '. Complete them on the Full MRV page.';
        }

        return $this->warnings;
    }

    /** 3d1: (a) classification rows 10-34, (b) tiers rows 41-65. */
    private function fillClassification(XlsxCellWriter $book, string $sheet, array $streams): void
    {
        $this->clearRange($book, $sheet, ['C', 'D', 'E', 'F', 'G', 'H'], 10, 34);
        $this->clearRange($book, $sheet, ['C', 'D', 'E', 'F', 'G', 'H', 'I'], 41, 65);

        foreach (array_slice($streams, 0, EadReference::MAX_STREAMS) as $i => $stream) {
            $row = 10 + $i;
            $book->setString($sheet, "C{$row}", $stream['description']);
            $book->setNumber($sheet, "E{$row}", round($stream['tonnes'], 2));
            $book->setString($sheet, "F{$row}", $stream['possible_category']);
            $book->setString($sheet, "G{$row}", $stream['category']);

            $row = 41 + $i;
            $book->setString($sheet, "D{$row}", $stream['category']);
            if ($stream['category'] === 'De minimis') {
                // Exempt from tiers (3d1 B38).
                continue;
            }
            $book->setNumber($sheet, "C{$row}", $stream['tier'] ? (int) $stream['tier'] : null);
            $book->setNumber($sheet, "E{$row}", is_numeric($stream['uncertainty']) ? round($stream['uncertainty'] / 100, 6) : null);
            $book->setString($sheet, "F{$row}", $stream['stream_type']);
            $book->setString($sheet, "G{$row}", $stream['accuracy_source']);
            $book->setString($sheet, "H{$row}", EadFullMrvService::permittedUncertainty($stream['tier']));

            if ($stream['tier'] && is_numeric($stream['uncertainty'])
                && $stream['uncertainty'] > EadReference::TIER_UNCERTAINTY[(int) $stream['tier']]) {
                $this->warnings[] = "Sheet 3d1: {$stream['id']} reports ±{$stream['uncertainty']}%, more than tier {$stream['tier']} allows. Choose a lower tier or explain why.";
            }
        }
    }

    /** 3d2: (a) description, (b) fuels rows 25-49, other inputs rows 60-84, (c) instruments. */
    private function fillCalculation(XlsxCellWriter $book, string $sheet, array $mrv, array $instruments): void
    {
        $book->setString($sheet, 'B10', $mrv['calculation_description']);

        // Columns D and E of both tables are EAD's lookups into 2c2.
        $this->clearRange($book, $sheet, ['B', 'C', 'F'], 25, 49);
        $this->clearRange($book, $sheet, ['B', 'C', 'F', 'G', 'H', 'I', 'J', 'K'], 60, 84);

        foreach (array_slice($mrv['streams'], 0, EadReference::MAX_STREAMS) as $i => $stream) {
            $row = 25 + $i;
            $book->setString($sheet, "B{$row}", $stream['id']);
            $book->setString($sheet, "C{$row}", $stream['fuel']);
            $book->setString($sheet, "F{$row}", $stream['data_source']);
        }
        if (count($mrv['streams']) > 10) {
            $this->warnings[] = "Sheet 3d2: EAD's activity lookups cover F01 to F10 only; check the activity of F11 onwards in sheet 2c2.";
        }

        for ($i = 0; $i < EadReference::MAX_INSTRUMENTS; $i++) {
            $row = self::MI_FIRST_ROW + 2 * $i;
            $book->setString($sheet, "B{$row}", sprintf('MI%02d', $i + 1));
            $this->clearRange($book, $sheet, ['C', 'D', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M'], $row, $row + 1);
        }

        $i = 0;
        foreach ($instruments as $instrument) {
            $streamId = $mrv['stream_ids'][$instrument['stream_key'] ?? ''] ?? null;
            if (($instrument['stream_key'] ?? '') !== '' && $streamId === null) {
                $this->warnings[] = "Sheet 3d2: instrument \"{$instrument['type']}\" belongs to a source stream with no entries this year, so it was left out.";
                continue;
            }
            if ($i >= EadReference::MAX_INSTRUMENTS) {
                break;
            }

            $row = self::MI_FIRST_ROW + 2 * $i++;
            $book->setString($sheet, "C{$row}", $streamId);
            $book->setString($sheet, "D{$row}", $instrument['type'] ?? null);
            $book->setString($sheet, "F{$row}", $instrument['location'] ?? null);
            $book->setString($sheet, "G{$row}", $instrument['unit'] ?? null);
            $book->setNumber($sheet, "H{$row}", $this->number($instrument['range_lower'] ?? null));
            $book->setNumber($sheet, "I{$row}", $this->number($instrument['range_upper'] ?? null));
            $book->setNumber($sheet, "J{$row}", $this->number($instrument['uncertainty'] ?? null));
            $book->setNumber($sheet, "K{$row}", $this->number($instrument['use_lower'] ?? null));
            $book->setNumber($sheet, "L{$row}", $this->number($instrument['use_upper'] ?? null));
        }
    }

    /** 3e1 / 3e2: no measurement-based approach. */
    private function fillMeasured(XlsxCellWriter $book, string $sources, string $approach): void
    {
        $this->clearRange($book, $sources, ['D', 'E'], 9, 33);
        $this->clearRange($book, $sources, ['C', 'D', 'E', 'F', 'G', 'H', 'I'], 40, 64);

        $book->setString($approach, 'B9', 'Not applicable. No emissions at this facility are determined by continuous emission measurement (CEMS); '
            . 'every source stream uses the calculation-based approach in sheets 3d1 and 3d2.');
        $this->clearRange($book, $approach, ['C', 'D', 'H', 'I'], 23, 37);
    }

    private function fillFallback(XlsxCellWriter $book, string $sheet, array $saved): void
    {
        $book->setString($sheet, 'B9', ($saved['fallback_description'] ?? null) ?: 'Not applicable. No fall-back methodology is used: '
            . 'every source stream is monitored with a tier under the calculation-based approach (sheets 3d1 and 3d2).');
        $book->setString($sheet, 'B21', ($saved['fallback_justification'] ?? null) ?: 'Not applicable.');
    }

    private function fillMethane(XlsxCellWriter $book, string $sheet, array $facts, array $saved): void
    {
        $book->setString($sheet, 'E9', $facts['volume']);
        $book->setString($sheet, 'E10', $facts['co2e']);
        $book->setString($sheet, 'E11', $facts['estimation_source']);
        $book->setString($sheet, 'E13', ($saved['key_sources'] ?? null) ?: $facts['key_sources']);
        $book->setString($sheet, 'E14', ($saved['procedures'] ?? null) ?: $facts['procedure']);
        $book->setString($sheet, 'E18', $saved['ldar_title'] ?? null);
        $book->setString($sheet, 'E19', $saved['ldar_description'] ?? null);
        $book->setString($sheet, 'E20', $saved['ldar_responsible'] ?? null);
    }

    /** 4h: verification text and data gaps rows 20-29. Dates are written as text for the same reason as tonnes. */
    private function fillVerification(XlsxCellWriter $book, string $sheet, array $saved, array $streamIds): void
    {
        $book->setString($sheet, 'C7', $saved['verification'] ?? null);
        $this->clearRange($book, $sheet, ['C', 'D', 'E', 'F', 'H', 'J'], 20, 29);

        foreach (array_slice($saved['data_gaps'] ?? [], 0, EadReference::MAX_DATA_GAPS) as $i => $gap) {
            $row = 20 + $i;
            $book->setString($sheet, "C{$row}", $streamIds[$gap['stream_key'] ?? ''] ?? ($gap['stream_key'] ?? null));
            $book->setString($sheet, "D{$row}", $this->date($gap['from'] ?? null));
            $book->setString($sheet, "E{$row}", $this->date($gap['until'] ?? null));
            $book->setString($sheet, "F{$row}", $gap['description'] ?? null);
            // Text, not a number: EAD's template formats this column as a date.
            $tonnes = $this->number($gap['tonnes'] ?? null);
            $book->setString($sheet, "H{$row}", $tonnes === null ? null : rtrim(rtrim(number_format($tonnes, 2, '.', ''), '0'), '.'));
            $book->setString($sheet, "J{$row}", $gap['source'] ?? null);
        }
    }

    /** 4I: roles rows 7-11, procedures (b) and (c), further QA (d). */
    private function fillManagement(XlsxCellWriter $book, string $sheet, array $saved): void
    {
        $this->clearRange($book, $sheet, ['C', 'F', 'M'], 7, 11);
        foreach (array_slice($saved['roles'] ?? [], 0, EadReference::MAX_ROLES) as $i => $role) {
            $book->setString($sheet, 'C' . (7 + $i), $role['title'] ?? null);
            $book->setString($sheet, 'F' . (7 + $i), $role['responsibilities'] ?? null);
        }

        $this->fillProcedure($book, $sheet, $saved['qa_equipment'] ?? [], 17, 3);
        $this->fillProcedure($book, $sheet, $saved['qa_validation'] ?? [], 28, 2);

        $book->setString($sheet, 'C37', $saved['qa_other'] ?? null);
    }

    /**
     * One procedure block: title, reference, diagram, then the description
     * over $descriptionRows rows, then responsible post and records location.
     */
    private function fillProcedure(XlsxCellWriter $book, string $sheet, array $procedure, int $firstRow, int $descriptionRows): void
    {
        $last = $firstRow + 4 + $descriptionRows;
        $this->clearRange($book, $sheet, ['E', 'M'], $firstRow, $last);

        $book->setString($sheet, 'E' . $firstRow, $procedure['title'] ?? null);
        $book->setString($sheet, 'E' . ($firstRow + 1), $procedure['reference'] ?? null);
        $book->setString($sheet, 'E' . ($firstRow + 2), $procedure['diagram'] ?? null);

        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) ($procedure['description'] ?? '')))));
        if (count($lines) > $descriptionRows) {
            $lines = [...array_slice($lines, 0, $descriptionRows - 1), implode(' ', array_slice($lines, $descriptionRows - 1))];
        }
        foreach ($lines as $n => $line) {
            $book->setString($sheet, 'E' . ($firstRow + 3 + $n), $line);
        }

        $book->setString($sheet, 'E' . ($firstRow + 3 + $descriptionRows), $procedure['responsible'] ?? null);
        $book->setString($sheet, 'E' . ($firstRow + 4 + $descriptionRows), $procedure['records'] ?? null);
    }

    /** 4J: measures rows 7-14, further information C17. */
    private function fillMitigation(XlsxCellWriter $book, string $sheet, array $saved): void
    {
        $this->clearRange($book, $sheet, ['C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M'], 7, 14);

        foreach (array_slice($saved['measures'] ?? [], 0, EadReference::MAX_MEASURES) as $i => $measure) {
            $row = 7 + $i;
            $book->setString($sheet, "C{$row}", $measure['description'] ?? null);
            $book->setString($sheet, "D{$row}", $measure['category'] ?? null);
            $book->setNumber($sheet, "E{$row}", $this->number($measure['scope'] ?? null));
            $book->setString($sheet, "F{$row}", $measure['gas'] ?? null);
            $book->setNumber($sheet, "G{$row}", $this->number($measure['start_year'] ?? null));
            $book->setString($sheet, "H{$row}", $measure['status'] ?? null);
            $book->setString($sheet, "I{$row}", $measure['reference'] ?? null);
            $book->setNumber($sheet, "J{$row}", $this->number($measure['reporting_reduction'] ?? null));
            $book->setNumber($sheet, "K{$row}", $this->number($measure['expected_reduction'] ?? null));
            $book->setString($sheet, "L{$row}", $measure['methodology'] ?? null);
            $book->setString($sheet, "M{$row}", $measure['verification'] ?? null);
        }

        $book->setString($sheet, 'C17', $saved['mitigation_other'] ?? null);
    }

    private function clearRange(XlsxCellWriter $book, string $sheet, array $columns, int $from, int $to): void
    {
        for ($row = $from; $row <= $to; $row++) {
            foreach ($columns as $column) {
                $book->clear($sheet, $column . $row);
            }
        }
    }

    private function number(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }

    private function date(?string $value): ?string
    {
        if (!$value) {
            return null;
        }
        try {
            return \Carbon\CarbonImmutable::parse($value)->format('d/m/Y');
        } catch (\Throwable) {
            return $value;
        }
    }
}
