<?php

namespace App\Support\Ead;

use RuntimeException;
use ZipArchive;

/**
 * Where things are in EAD's MRV workbook, and a check that an uploaded file
 * really is that workbook in the layout we fill.
 *
 * Sheets are found by their code (1b, 2c1, 2c2), not their full tab name,
 * because v8 already has stray spaces in names ("1b_Guidance ") that a later
 * version may tidy. The anchors are label cells next to the cells we write:
 * if EAD moves a table, an anchor stops matching and the upload is refused
 * instead of data landing in the wrong rows.
 */
final class EadTemplateLayout
{
    public const GUIDANCE = '1b';
    public const IDENTIFIERS = '2c1';
    public const FACILITY = '2c2';

    /** code => [cell => text the label must contain, lower-case] */
    private const ANCHORS = [
        self::GUIDANCE => [
            'B38' => 'not in-scope',
            'B41' => 'fully-electric',
        ],
        self::IDENTIFIERS => [
            'D5' => 'entity/company name',
            'D7' => 'facility name',
            'D9' => 'environmental permit number',
            'D11' => 'coordinates',
            'C30' => 'primary contact',
            'E30' => 'title',
            'E36' => 'email',
            'C38' => 'alternative contact',
            'E44' => 'email',
        ],
        self::FACILITY => [
            'C10' => 'primary business sector',
            'C12' => 'primary activity',
            'C16' => 'product id',
            'C17' => 'p01',
            'C26' => 'p10',
            'C30' => 'estimated annual emissions',
            'C42' => 'emission source id',
            'C43' => 's01',
            'C67' => 's25',
            'C69' => 'methane',
            'C74' => 'source stream id',
            'C75' => 'f01',
            'C99' => 'f25',
        ],
    ];

    /** Guards against zip bombs: real templates are ~0.4 MB packed, ~3 MB unpacked. */
    private const MAX_UNPACKED_BYTES = 60 * 1024 * 1024;
    private const MAX_ENTRIES = 3000;

    /**
     * @return array{ok: bool, errors: string[], sheets: array<string, string>}
     */
    public static function inspect(string $bytes): array
    {
        $errors = self::checkArchive($bytes);
        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors, 'sheets' => []];
        }

        try {
            $writer = XlsxCellWriter::open($bytes);
        } catch (RuntimeException $e) {
            return ['ok' => false, 'errors' => [$e->getMessage()], 'sheets' => []];
        }

        $sheets = self::resolveSheets($writer->sheetNames());
        foreach (array_keys(self::ANCHORS) as $code) {
            if (!isset($sheets[$code])) {
                $errors[] = "Sheet {$code} is missing. Upload the blank MRV Reporting Template from facilitymrv.ead.ae.";
            }
        }

        if ($errors === []) {
            foreach (self::ANCHORS as $code => $anchors) {
                foreach ($anchors as $cell => $expected) {
                    $actual = strtolower(trim((string) $writer->read($sheets[$code], $cell)));
                    if (!str_contains($actual, $expected)) {
                        $errors[] = "Sheet {$sheets[$code]}, cell {$cell}: expected \"{$expected}\", found \""
                            . mb_strimwidth($actual, 0, 60, '…') . '". This template version is laid out differently.';
                    }
                }
            }
        }

        return ['ok' => $errors === [], 'errors' => array_slice($errors, 0, 5), 'sheets' => $sheets];
    }

    /**
     * @param string[] $names
     * @return array<string, string> code => actual tab name
     */
    public static function resolveSheets(array $names): array
    {
        $found = [];
        foreach ($names as $name) {
            $code = strtolower(trim(strtok(trim($name), '_ -') ?: ''));
            if (isset(self::ANCHORS[$code]) && !isset($found[$code])) {
                $found[$code] = $name;
            }
        }

        return $found;
    }

    private static function checkArchive(string $bytes): array
    {
        $path = tempnam(sys_get_temp_dir(), 'ead-check-');
        file_put_contents($path, $bytes);

        try {
            $zip = new ZipArchive();
            if ($zip->open($path) !== true) {
                return ['The file is not a valid .xlsx workbook.'];
            }

            if ($zip->numFiles > self::MAX_ENTRIES) {
                return ['The workbook has an unexpected structure.'];
            }

            $unpacked = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $unpacked += (int) ($zip->statIndex($i)['size'] ?? 0);
            }
            $hasWorkbook = $zip->locateName('xl/workbook.xml') !== false;
            $zip->close();

            if ($unpacked > self::MAX_UNPACKED_BYTES) {
                return ['The workbook is too large to process.'];
            }
            if (!$hasWorkbook) {
                return ['The file is not an Excel workbook (.xlsx).'];
            }

            return [];
        } finally {
            @unlink($path);
        }
    }
}
