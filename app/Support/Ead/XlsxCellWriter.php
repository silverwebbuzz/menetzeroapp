<?php

namespace App\Support\Ead;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;
use ZipArchive;

/**
 * Writes cell values into an existing .xlsx by editing its sheet XML in place.
 *
 * EAD's workbook is not round-tripped through PhpSpreadsheet on purpose: it
 * keeps its drop-downs in x14 extension lists, which PhpSpreadsheet drops on
 * save, and it carries external links and named ranges a full re-save can
 * damage. Here only the <c> elements we write change; styles, merges,
 * validations, drawings and formulas are left byte-for-byte as EAD made them.
 * Excel is told to recalculate on open so formulas that read our cells
 * (e.g. 3d1 pulling source stream IDs from 2c2) show current values.
 *
 * Writing into a formula cell throws: it means the template changed under us,
 * and silently replacing EAD's formula would be worse than failing.
 */
final class XlsxCellWriter
{
    private const NS_MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const NS_DOC_REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const NS_PKG_REL = 'http://schemas.openxmlformats.org/package/2006/relationships';
    private const NS_XML = 'http://www.w3.org/XML/1998/namespace';

    /** Excel's limit on characters in one cell. */
    private const MAX_CELL_CHARS = 32767;

    private ZipArchive $zip;

    private string $tempPath;

    /** @var array<string, string> sheet name => zip path of its XML */
    private array $sheetPaths = [];

    /** @var array<string, DOMDocument> zip path => parsed XML, for every part read */
    private array $docs = [];

    /** @var array<string, true> zip paths changed since open */
    private array $dirty = [];

    private ?array $sharedStrings = null;

    private function __construct()
    {
    }

    public static function open(string $bytes): self
    {
        $writer = new self();
        $writer->tempPath = tempnam(sys_get_temp_dir(), 'ead-xlsx-');
        file_put_contents($writer->tempPath, $bytes);

        $writer->zip = new ZipArchive();
        if ($writer->zip->open($writer->tempPath) !== true) {
            @unlink($writer->tempPath);
            throw new RuntimeException('The file is not a valid .xlsx workbook.');
        }

        $writer->indexSheets();

        return $writer;
    }

    public function __destruct()
    {
        if (isset($this->tempPath) && is_file($this->tempPath)) {
            @unlink($this->tempPath);
        }
    }

    /** @return string[] */
    public function sheetNames(): array
    {
        return array_keys($this->sheetPaths);
    }

    public function hasSheet(string $sheet): bool
    {
        return isset($this->sheetPaths[$sheet]);
    }

    /** The cell's displayed text (shared, inline, number or boolean), or null if empty. */
    public function read(string $sheet, string $ref): ?string
    {
        $cell = $this->findCell($sheet, $ref);
        if (!$cell) {
            return null;
        }

        $type = $cell->getAttribute('t');
        if ($type === 'inlineStr') {
            return $this->textOf($cell);
        }

        $value = $this->child($cell, 'v')?->textContent;
        if ($value === null) {
            return null;
        }

        return match ($type) {
            's' => $this->sharedString((int) $value),
            'b' => $value === '1' ? 'TRUE' : 'FALSE',
            default => $value,
        };
    }

    public function isFormula(string $sheet, string $ref): bool
    {
        $cell = $this->findCell($sheet, $ref);

        return $cell !== null && $this->child($cell, 'f') !== null;
    }

    public function setString(string $sheet, string $ref, ?string $text): void
    {
        $text = $this->cleanText((string) $text);
        if ($text === '') {
            $this->clear($sheet, $ref);

            return;
        }

        $cell = $this->writableCell($sheet, $ref);
        $doc = $cell->ownerDocument;
        $cell->setAttribute('t', 'inlineStr');
        $is = $doc->createElementNS(self::NS_MAIN, 'is');
        $t = $doc->createElementNS(self::NS_MAIN, 't');
        $t->setAttributeNS(self::NS_XML, 'xml:space', 'preserve');
        $t->appendChild($doc->createTextNode($text));
        $is->appendChild($t);
        $cell->appendChild($is);
    }

    public function setNumber(string $sheet, string $ref, float|int|null $number): void
    {
        if ($number === null || !is_finite((float) $number)) {
            $this->clear($sheet, $ref);

            return;
        }

        $cell = $this->writableCell($sheet, $ref);
        $formatted = rtrim(rtrim(number_format((float) $number, 6, '.', ''), '0'), '.');
        $cell->appendChild($cell->ownerDocument->createElementNS(self::NS_MAIN, 'v', $formatted === '-0' ? '0' : $formatted));
    }

    public function setBool(string $sheet, string $ref, ?bool $value): void
    {
        if ($value === null) {
            $this->clear($sheet, $ref);

            return;
        }

        $cell = $this->writableCell($sheet, $ref);
        $cell->setAttribute('t', 'b');
        $cell->appendChild($cell->ownerDocument->createElementNS(self::NS_MAIN, 'v', $value ? '1' : '0'));
    }

    /** Empties a value cell but keeps its formatting. Formula cells are left alone. */
    public function clear(string $sheet, string $ref): void
    {
        $cell = $this->findCell($sheet, $ref);
        if (!$cell || $this->child($cell, 'f') !== null) {
            return;
        }

        $this->emptyCell($cell);
        $this->dirty[$this->sheetPaths[$sheet]] = true;
    }

    /** The finished workbook. */
    public function save(): string
    {
        $this->forceRecalculationOnOpen();

        foreach (array_keys($this->dirty) as $path) {
            $this->zip->addFromString($path, $this->docs[$path]->saveXML());
        }
        $this->zip->close();

        $bytes = file_get_contents($this->tempPath);
        @unlink($this->tempPath);

        return $bytes;
    }

    // ------------------------------------------------------------------

    private function indexSheets(): void
    {
        $workbook = $this->doc('xl/workbook.xml');
        $rels = $this->doc('xl/_rels/workbook.xml.rels');

        $targets = [];
        foreach ($rels->getElementsByTagNameNS(self::NS_PKG_REL, 'Relationship') as $rel) {
            $targets[$rel->getAttribute('Id')] = $rel->getAttribute('Target');
        }

        foreach ($workbook->getElementsByTagNameNS(self::NS_MAIN, 'sheet') as $sheet) {
            $target = $targets[$sheet->getAttributeNS(self::NS_DOC_REL, 'id')] ?? null;
            if ($target === null) {
                continue;
            }
            $path = str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/' . $target;
            $this->sheetPaths[$sheet->getAttribute('name')] = $path;
        }
    }

    private function doc(string $path): DOMDocument
    {
        if (isset($this->docs[$path])) {
            return $this->docs[$path];
        }

        $xml = $this->zip->getFromName($path);
        if ($xml === false) {
            throw new RuntimeException("The workbook is missing {$path}.");
        }

        $doc = new DOMDocument();
        $doc->preserveWhiteSpace = true;
        if (!$doc->loadXML($xml, LIBXML_NONET)) {
            throw new RuntimeException("Could not read {$path} in the workbook.");
        }

        return $this->docs[$path] = $doc;
    }

    private function sheetDoc(string $sheet): DOMDocument
    {
        if (!isset($this->sheetPaths[$sheet])) {
            throw new RuntimeException("The workbook has no sheet named \"{$sheet}\".");
        }

        return $this->doc($this->sheetPaths[$sheet]);
    }

    private function xpath(DOMDocument $doc): DOMXPath
    {
        $xpath = new DOMXPath($doc);
        $xpath->registerNamespace('m', self::NS_MAIN);

        return $xpath;
    }

    private function findCell(string $sheet, string $ref): ?DOMElement
    {
        [, $row] = $this->splitRef($ref);
        $node = $this->xpath($this->sheetDoc($sheet))
            ->query("/m:worksheet/m:sheetData/m:row[@r='{$row}']/m:c[@r='{$ref}']")
            ->item(0);

        return $node instanceof DOMElement ? $node : null;
    }

    /** The cell, created if missing and emptied, ready for a new value. */
    private function writableCell(string $sheet, string $ref): DOMElement
    {
        $cell = $this->findCell($sheet, $ref) ?? $this->insertCell($sheet, $ref);

        if ($this->child($cell, 'f') !== null) {
            throw new RuntimeException("Cell {$ref} on \"{$sheet}\" holds a formula; the template layout is not the one this export expects.");
        }

        $this->emptyCell($cell);
        $this->dirty[$this->sheetPaths[$sheet]] = true;

        return $cell;
    }

    private function emptyCell(DOMElement $cell): void
    {
        while ($cell->firstChild) {
            $cell->removeChild($cell->firstChild);
        }
        $cell->removeAttribute('t');
    }

    private function insertCell(string $sheet, string $ref): DOMElement
    {
        $doc = $this->sheetDoc($sheet);
        [$column, $rowNumber] = $this->splitRef($ref);
        $sheetData = $this->xpath($doc)->query('/m:worksheet/m:sheetData')->item(0);

        $row = null;
        $before = null;
        foreach ($sheetData->childNodes as $candidate) {
            if (!$candidate instanceof DOMElement) {
                continue;
            }
            $r = (int) $candidate->getAttribute('r');
            if ($r === $rowNumber) {
                $row = $candidate;
                break;
            }
            if ($r > $rowNumber) {
                $before = $candidate;
                break;
            }
        }

        if (!$row) {
            $row = $doc->createElementNS(self::NS_MAIN, 'row');
            $row->setAttribute('r', (string) $rowNumber);
            $sheetData->insertBefore($row, $before);
        }
        // A row's spans are only a hint; a stale one can upset Excel.
        $row->removeAttribute('spans');

        $cell = $doc->createElementNS(self::NS_MAIN, 'c');
        $cell->setAttribute('r', $ref);

        $index = $this->columnIndex($column);
        $next = null;
        foreach ($row->childNodes as $candidate) {
            if ($candidate instanceof DOMElement
                && $this->columnIndex($this->splitRef($candidate->getAttribute('r'))[0]) > $index) {
                $next = $candidate;
                break;
            }
        }
        $row->insertBefore($cell, $next);

        return $cell;
    }

    private function forceRecalculationOnOpen(): void
    {
        $doc = $this->doc('xl/workbook.xml');
        $root = $doc->documentElement;
        $calcPr = $doc->getElementsByTagNameNS(self::NS_MAIN, 'calcPr')->item(0);

        if (!$calcPr) {
            // calcPr sits after definedNames and before these, per the schema.
            $calcPr = $doc->createElementNS(self::NS_MAIN, 'calcPr');
            $next = null;
            foreach ($root->childNodes as $child) {
                if ($child instanceof DOMElement && in_array($child->localName, [
                    'oleSize', 'customWorkbookViews', 'pivotCaches', 'smartTagPr', 'smartTagTypes',
                    'webPublishing', 'fileRecoveryPr', 'webPublishObjects', 'extLst',
                ], true)) {
                    $next = $child;
                    break;
                }
            }
            $root->insertBefore($calcPr, $next);
        }

        $calcPr->setAttribute('fullCalcOnLoad', '1');
        $this->dirty['xl/workbook.xml'] = true;
    }

    private function sharedString(int $index): ?string
    {
        if ($this->sharedStrings === null) {
            $this->sharedStrings = [];
            if ($this->zip->locateName('xl/sharedStrings.xml') !== false) {
                foreach ($this->doc('xl/sharedStrings.xml')->getElementsByTagNameNS(self::NS_MAIN, 'si') as $si) {
                    $this->sharedStrings[] = $this->textOf($si);
                }
            }
        }

        return $this->sharedStrings[$index] ?? null;
    }

    /** All <t> text under an element, skipping phonetic runs. */
    private function textOf(DOMElement $element): string
    {
        $text = '';
        foreach ($element->getElementsByTagNameNS(self::NS_MAIN, 't') as $t) {
            if ($t->parentNode instanceof DOMElement && $t->parentNode->localName === 'rPh') {
                continue;
            }
            $text .= $t->textContent;
        }

        return $text;
    }

    private function child(DOMElement $element, string $localName): ?DOMElement
    {
        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMElement && $child->localName === $localName) {
                return $child;
            }
        }

        return null;
    }

    private function cleanText(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", trim($text));
        // Characters XML 1.0 cannot carry would corrupt the sheet.
        $text = preg_replace('/[^\x{9}\x{A}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text) ?? '';

        return mb_substr($text, 0, self::MAX_CELL_CHARS);
    }

    /** @return array{0: string, 1: int} */
    private function splitRef(string $ref): array
    {
        if (!preg_match('/^([A-Z]{1,3})([1-9][0-9]*)$/', $ref, $m)) {
            throw new RuntimeException("Invalid cell reference {$ref}.");
        }

        return [$m[1], (int) $m[2]];
    }

    private function columnIndex(string $column): int
    {
        $index = 0;
        foreach (str_split($column) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return $index;
    }
}
