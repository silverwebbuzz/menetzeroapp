<?php

namespace Tests\Support;

use ZipArchive;

/**
 * A minimal workbook laid out like EAD's MRV Template v8 at the cells the
 * export reads and writes. EAD's own file is confidential and is not kept in
 * the repository, so tests build this instead. It also carries the parts a
 * careless writer would destroy: an x14 drop-down list, a merged range and a
 * formula that reads a cell we fill.
 */
final class FakeEadTemplate
{
    public const GUIDANCE = '1b_Guidance ';
    public const IDENTIFIERS = '2c1_ Identifiers';
    public const FACILITY = '2c2_Facility Description';
    public const STREAMS = '3d1_Source Streams (Calculated)';

    public static function bytes(array $overrides = []): string
    {
        $sheets = [
            self::GUIDANCE => [
                'B38' => 'If you believe you are not in-scope for this exercise, please elaborate below:',
                'B41' => 'If my facility is fully-electric, do I need to fill out this template?',
            ],
            self::IDENTIFIERS => [
                'D5' => 'Entity/Company name ', 'D6' => 'Group/Parent Entity (if Applicable)',
                'D7' => 'Facility Name (as stated in the Environmental Permit)', 'D8' => 'Economic Licence Number',
                'D9' => 'Environmental Permit Number', 'D10' => 'Facility Address',
                'D11' => 'Coordinates of the Facility’s Main Entrance',
                'C30' => 'Primary contact (*):', 'E30' => 'Title:', 'E36' => 'Email address:',
                'C38' => 'Alternative contact:', 'E44' => 'Email address:',
            ],
            self::FACILITY => [
                'C10' => 'What is your primary business sector? ', 'K10' => 'Energy',
                'C12' => 'What is the primary activity carried out in this facility? ', 'K12' => 'Combustion of fuels',
                'C16' => 'Product ID', 'D17' => 'Refinery products', 'G17' => true, 'D18' => 'EAF high alloy steel',
                'C30' => 'Estimated annual emissions', 'H30' => 't CO2e',
                'C42' => 'Emission source ID', 'D43' => 'x', 'E43' => 'P01', 'G43' => 100000, 'J43' => 'Calculation-based',
                'D44' => 'xx',
                'C69' => 'Do methane emissions occur at your facility?', 'I69' => true,
                'C74' => 'Source Stream ID', 'D75' => 'xyz', 'F75' => 'Fuel combusted', 'G75' => 10000, 'H75' => 'MWh',
            ],
            self::STREAMS => [
                'B9' => 'Source stream ID',
                'B10' => ['f' => "'2c2_Facility Description'!C75", 'v' => 'F01'],
            ],
        ];

        for ($i = 1; $i <= 10; $i++) {
            $sheets[self::FACILITY]['C' . (16 + $i)] = sprintf('P%02d', $i);
        }
        for ($i = 1; $i <= 25; $i++) {
            $sheets[self::FACILITY]['C' . (42 + $i)] = sprintf('S%02d', $i);
            $sheets[self::FACILITY]['C' . (74 + $i)] = sprintf('F%02d', $i);
        }

        foreach ($overrides as $sheet => $cells) {
            $sheets[$sheet] = array_merge($sheets[$sheet] ?? [], $cells);
        }

        return self::zip($sheets);
    }

    private static function zip(array $sheets): string
    {
        $strings = [];
        $sheetXml = [];
        $n = 0;
        foreach ($sheets as $name => $cells) {
            $n++;
            $sheetXml[$n] = self::sheetXml($cells, $strings, $name === self::FACILITY);
        }

        $path = tempnam(sys_get_temp_dir(), 'fake-ead-');
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);

        $overrides = '';
        foreach (array_keys($sheetXml) as $i) {
            $overrides .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }
        // [Content_Types].xml first and an xl/ part second, as Excel writes them.
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>'
            . $overrides . '</Types>');

        $sheetEntries = '';
        $rels = '';
        $i = 0;
        foreach (array_keys($sheets) as $name) {
            $i++;
            $sheetEntries .= '<sheet name="' . htmlspecialchars($name, ENT_XML1) . '" sheetId="' . $i . '" r:id="rId' . $i . '"/>';
            $rels .= '<Relationship Id="rId' . $i . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $i . '.xml"/>';
        }
        $rels .= '<Relationship Id="rId99" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>';

        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>' . $sheetEntries . '</sheets><calcPr calcId="191029"/></workbook>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '</Relationships>');

        $si = '';
        foreach (array_keys($strings) as $text) {
            $si .= '<si><t xml:space="preserve">' . htmlspecialchars($text, ENT_XML1) . '</t></si>';
        }
        $zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="' . count($strings) . '" uniqueCount="' . count($strings) . '">' . $si . '</sst>');

        foreach ($sheetXml as $i => $xml) {
            $zip->addFromString("xl/worksheets/sheet{$i}.xml", $xml);
        }
        $zip->close();

        $bytes = file_get_contents($path);
        @unlink($path);

        return $bytes;
    }

    private static function sheetXml(array $cells, array &$strings, bool $withExtras): string
    {
        $rows = [];
        foreach ($cells as $ref => $value) {
            preg_match('/^([A-Z]+)(\d+)$/', $ref, $m);
            $rows[(int) $m[2]][$m[1]] = $value;
        }
        ksort($rows);

        $data = '';
        foreach ($rows as $r => $columns) {
            uksort($columns, fn ($a, $b) => strlen($a) <=> strlen($b) ?: strcmp($a, $b));
            $data .= '<row r="' . $r . '" spans="2:15">';
            foreach ($columns as $column => $value) {
                $ref = $column . $r;
                if (is_array($value)) {
                    $data .= '<c r="' . $ref . '" s="5" t="str"><f>' . htmlspecialchars($value['f'], ENT_XML1) . '</f><v>' . $value['v'] . '</v></c>';
                } elseif (is_bool($value)) {
                    $data .= '<c r="' . $ref . '" s="7" t="b"><v>' . ($value ? 1 : 0) . '</v></c>';
                } elseif (is_int($value) || is_float($value)) {
                    $data .= '<c r="' . $ref . '" s="8"><v>' . $value . '</v></c>';
                } else {
                    $strings[$value] ??= count($strings);
                    $data .= '<c r="' . $ref . '" s="9" t="s"><v>' . $strings[$value] . '</v></c>';
                }
            }
            $data .= '</row>';
        }

        $extras = $withExtras
            ? '<mergeCells count="1"><mergeCell ref="C33:M35"/></mergeCells>'
                . '<extLst><ext uri="{CCE6A557-97BC-4b89-ADB6-D9C93CAAB3DF}" xmlns:x14="http://schemas.microsoft.com/office/spreadsheetml/2009/9/main">'
                . '<x14:dataValidations count="1" xmlns:xm="http://schemas.microsoft.com/office/excel/2006/main">'
                . '<x14:dataValidation type="list" allowBlank="1"><x14:formula1><xm:f>\'4k - Reference Lists\'!$B$13:$B$68</xm:f></x14:formula1>'
                . '<xm:sqref>D17:D26</xm:sqref></x14:dataValidation></x14:dataValidations></ext></extLst>'
            : '';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheetData>' . $data . '</sheetData>' . $extras . '</worksheet>';
    }
}
