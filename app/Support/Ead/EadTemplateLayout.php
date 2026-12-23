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

    // Full MRV, for facilities at or above 25,000 tCO2e.
    public const STREAMS = '3d1';
    public const CALCULATION = '3d2';
    public const MEASURED = '3e1';
    public const MEASUREMENT = '3e2';
    public const FALLBACK = '3f';
    public const METHANE = '3g';
    public const VERIFICATION = '4h';
    public const MANAGEMENT = '4i';
    public const MITIGATION = '4j';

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

    /**
     * Checked separately: a template whose later sheets differ can still
     * carry the short declaration, so a mismatch here only skips 3d1 to 4J.
     */
    private const FULL_ANCHORS = [
        self::STREAMS => [
            'B9' => 'source stream id',
            'E9' => 'estimated emissions',
            'G9' => 'selected category',
            'B40' => 'source stream id',
            'C40' => 'tier level',
            'H40' => 'permitted level',
        ],
        self::CALCULATION => [
            'B24' => 'source stream id',
            'F24' => 'source',
            'B59' => 'source stream id',
            'B91' => 'ref',
            'C91' => 'associated source stream',
            'J91' => 'uncertainty',
        ],
        self::MEASURED => [
            'B8' => 'emission source id',
            'D8' => 'category',
            'C39' => 'tier level',
        ],
        self::MEASUREMENT => [
            'B22' => 'measurement point id',
        ],
        self::FALLBACK => [
            'C7' => 'fall-back',
            'C19' => 'justification',
        ],
        self::METHANE => [
            'B9' => 'annual volume of methane',
            'B10' => 'co2e from methane',
            'B18' => 'title of procedure',
        ],
        self::VERIFICATION => [
            'C19' => 'source stream or other id',
            'H19' => 'estimated emissions',
        ],
        self::MANAGEMENT => [
            'C6' => 'job title',
            'C17' => 'title of procedure',
            'C28' => 'title of procedure',
            'C36' => 'further details',
        ],
        self::MITIGATION => [
            'C5' => 'description of measure',
            'M5' => 'verification',
            'C16' => 'other information',
        ],
    ];

    /** Guards against zip bombs: real templates are ~0.4 MB packed, ~3 MB unpacked. */
    private const MAX_UNPACKED_BYTES = 60 * 1024 * 1024;
    private const MAX_ENTRIES = 3000;

    /**
     * @return array{ok: bool, errors: string[], sheets: array<string, string>, full_ok: bool, full_errors: string[]}
     */
    public static function inspect(string $bytes): array
    {
        $errors = self::checkArchive($bytes);
        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors, 'sheets' => [], 'full_ok' => false, 'full_errors' => []];
        }

        try {
            $writer = XlsxCellWriter::open($bytes);
        } catch (RuntimeException $e) {
            return ['ok' => false, 'errors' => [$e->getMessage()], 'sheets' => [], 'full_ok' => false, 'full_errors' => []];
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

        $fullErrors = self::checkAnchors($writer, $sheets, self::FULL_ANCHORS);

        return [
            'ok' => $errors === [],
            'errors' => array_slice($errors, 0, 5),
            'sheets' => $sheets,
            'full_ok' => $fullErrors === [],
            'full_errors' => array_slice($fullErrors, 0, 5),
        ];
    }

    private static function checkAnchors(XlsxCellWriter $writer, array $sheets, array $anchorSets): array
    {
        $errors = [];
        foreach ($anchorSets as $code => $anchors) {
            if (!isset($sheets[$code])) {
                $errors[] = "Sheet {$code} is missing.";
                continue;
            }
            foreach ($anchors as $cell => $expected) {
                $actual = strtolower(trim((string) $writer->read($sheets[$code], $cell)));
                if (!str_contains($actual, $expected)) {
                    $errors[] = "Sheet {$sheets[$code]}, cell {$cell}: expected \"{$expected}\".";
                }
            }
        }

        return $errors;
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
            if ((isset(self::ANCHORS[$code]) || isset(self::FULL_ANCHORS[$code])) && !isset($found[$code])) {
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
