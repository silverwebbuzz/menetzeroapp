<?php

namespace App\Services\Ead;

use App\Models\Location;
use App\Support\Ead\EadReference;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * One ZIP with everything behind a facility's EAD figure: the filled workbook,
 * every invoice or document attached to a counted entry, and an index that
 * ties each file to its entry, quantity and tonnes. It is what the operator
 * keeps for EAD's five years and hands to a verifier.
 */
class EadEvidencePack
{
    /**
     * @param array{name: string, bytes: string}|null $workbook
     * @return array{path: string, missing_files: int} a temporary file; the caller deletes it after sending
     */
    public function build(Location $location, string $facilityName, array $emissions, array $evidence, ?array $workbook): array
    {
        $path = tempnam(sys_get_temp_dir(), 'ead-pack-');
        $zip = new ZipArchive();
        if ($path === false || $zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the evidence pack. Please try again.');
        }

        if ($workbook) {
            $zip->addFromString($workbook['name'], $workbook['bytes']);
        }

        // Only this company's own entry documents, the same rule as the entry download.
        $prefix = "measurement-documents/{$location->company_id}/";
        $disk = Storage::disk('local');
        $missing = 0;
        $rows = [];

        foreach ($evidence['entries'] as $entry) {
            $files = [];
            foreach ($entry['documents'] as $n => $doc) {
                if (!str_starts_with($doc['path'], $prefix) || !$disk->exists($doc['path'])) {
                    $files[] = 'MISSING: ' . $doc['filename'];
                    $missing++;
                    continue;
                }

                $name = sprintf('evidence/%d-%d-%s', $entry['id'], $n + 1, $this->safeName($doc['filename']));
                $zip->addFromString($name, (string) $disk->get($doc['path']));
                $files[] = $name;
            }

            $rows[] = [
                $entry['id'],
                $entry['date'],
                $entry['period'],
                $entry['source'],
                $entry['fuel'],
                $entry['quantity'],
                $entry['unit'],
                $entry['share'],
                $entry['co2_tonnes'],
                $entry['ch4_tonnes'],
                $entry['tonnes'],
                $entry['factor'],
                $entry['supplier'],
                $entry['invoice_number'],
                $entry['from_bill'] ? 'Upload bill' : 'Entered',
                $files ? implode(' | ', $files) : 'NO DOCUMENT',
                implode(' ', $entry['warnings']),
            ];
        }

        $zip->addFromString('index.csv', $this->csv([
            'Entry ID', 'Entry date', 'Period covered', 'Emission source', 'Fuel', 'Quantity', 'Unit',
            'Share in year', 'CO2 (t)', 'CH4 (t CO2e, AR5)', 'Total (t CO2e)', 'Emission factor',
            'Supplier', 'Invoice number', 'How entered', 'Evidence files', 'Check',
        ], $rows));

        $zip->addFromString('README.txt', $this->readme($location, $facilityName, $emissions, $evidence, $workbook, $missing));

        if (!$zip->close()) {
            @unlink($path);
            throw new RuntimeException('Could not create the evidence pack. Please try again.');
        }

        return ['path' => $path, 'missing_files' => $missing];
    }

    private function readme(Location $location, string $facilityName, array $emissions, array $evidence, ?array $workbook, int $missing): string
    {
        $counts = $evidence['counts'];
        $lines = [
            "EAD Facility-Level MRV evidence pack",
            "Facility: {$facilityName} ({$location->name})",
            "Calendar year: {$emissions['year']}",
            'Prepared: ' . now()->format('d M Y H:i') . ' (UTC)',
            '',
            sprintf('Scope 1 CO2 + CH4: %s t CO2e (CO2 %s t, CH4 %s t CO2e at AR5 GWP %d).',
                number_format($emissions['total_tonnes'], 2), number_format($emissions['co2_tonnes'], 2),
                number_format($emissions['ch4_tonnes'], 2), EadReference::CH4_GWP_AR5),
            sprintf("Entries counted: %d. With a document: %d. Without: %d. Coverage by tonnes: %s.",
                $counts['entries'], $counts['with_document'], $counts['missing'],
                $evidence['coverage_percent'] === null ? 'n/a' : $evidence['coverage_percent'] . '%'),
            '',
            'Contents',
            $workbook ? "- {$workbook['name']}: the filled EAD workbook." : '- No workbook: the blank EAD template has not been uploaded.',
            '- index.csv: one row per counted entry, with its quantity, tonnes and evidence file.',
            '- evidence/: the documents, named <entry ID>-<n>-<original name>.',
            '',
            'An entry whose period runs past the year is counted in part; index.csv gives the share.',
            'Entries marked NO DOCUMENT need an invoice or meter record before submission.',
        ];
        if ($missing > 0) {
            $lines[] = "{$missing} attached file(s) could not be found and are marked MISSING in index.csv.";
        }
        $lines[] = '';
        $lines[] = 'EAD requires these records to be kept for at least five years.';

        return implode("\r\n", $lines) . "\r\n";
    }

    private function csv(array $header, array $rows): string
    {
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF"); // so Excel reads it as UTF-8
        foreach ([$header, ...$rows] as $row) {
            // Neutralise spreadsheet formulas in text a user or a bill supplied.
            fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v, $row));
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return $csv;
    }

    private function safeName(string $filename): string
    {
        $ext = Str::lower(pathinfo($filename, PATHINFO_EXTENSION));
        $base = Str::slug(pathinfo($filename, PATHINFO_FILENAME)) ?: 'document';

        return Str::limit($base, 80, '') . ($ext !== '' && preg_match('/^[a-z0-9]{1,8}$/', $ext) ? ".{$ext}" : '');
    }
}
