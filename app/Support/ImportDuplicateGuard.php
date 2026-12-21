<?php

namespace App\Support;

use App\Models\MeasurementData;
use Illuminate\Support\Carbon;

/**
 * Finds rows of an import file that are already saved, so uploading the same
 * file twice does not count its emissions twice.
 *
 * Rows are matched by number, not only by content: a company can have two real
 * rows that look the same (two vans that each drove 1,200 km). Two such rows in
 * a first upload are both saved, and uploading the file again saves neither.
 *
 * Use a new instance for each import, inside its transaction. The entries of a
 * measurement are read the first time it is asked about, before this file adds
 * any to it.
 */
class ImportDuplicateGuard
{
    /** @var array<int, array<string, int>> measurement id => row key => saved entries not yet matched */
    private array $saved = [];

    /** @var array<string, true> rows let through by this import */
    private array $added = [];

    /**
     * @param  array<int, int>  $sourcesByFactor  Emission sources whose entries differ by something only the
     *                                            factor records, such as car or van for a vehicle.
     */
    public function __construct(private array $sourcesByFactor = []) {}

    public function isAlreadySaved(int $measurementId, array $entry): bool
    {
        $this->saved[$measurementId] ??= MeasurementData::where('measurement_id', $measurementId)
            ->get(['emission_source_id', 'fuel_type', 'unit', 'quantity', 'entry_date', 'emission_factor_id'])
            ->countBy(fn (MeasurementData $row) => $this->key($row->getAttributes()))
            ->all();

        $key = $this->key($entry);
        if (($this->saved[$measurementId][$key] ?? 0) === 0) {
            return false;
        }
        $this->saved[$measurementId][$key]--;

        return true;
    }

    /** True if this import already added an identical row, so the user can be told about it. */
    public function repeatsRowInFile(int $measurementId, array $entry): bool
    {
        $key = $measurementId . '|' . $this->key($entry);
        $repeats = isset($this->added[$key]);
        $this->added[$key] = true;

        return $repeats;
    }

    /** "2-4, 9" for a list of row numbers. */
    public static function rowList(array $rows): string
    {
        $ranges = [];
        foreach ($rows as $row) {
            $last = array_key_last($ranges);
            if ($last !== null && $ranges[$last][1] === $row - 1) {
                $ranges[$last][1] = $row;
            } else {
                $ranges[] = [$row, $row];
            }
        }

        return implode(', ', array_map(fn ($r) => $r[0] === $r[1] ? (string) $r[0] : "{$r[0]}-{$r[1]}", $ranges));
    }

    private function key(array $entry): string
    {
        $source = (int) $entry['emission_source_id'];

        return implode('|', [
            $source,
            mb_strtolower(trim((string) ($entry['fuel_type'] ?? ''))),
            mb_strtolower(trim((string) $entry['unit'])),
            // The column keeps four decimals.
            number_format((float) $entry['quantity'], 4, '.', ''),
            empty($entry['entry_date']) ? '' : Carbon::parse($entry['entry_date'])->toDateString(),
            in_array($source, $this->sourcesByFactor, true) ? (int) $entry['emission_factor_id'] : '',
        ]);
    }
}
