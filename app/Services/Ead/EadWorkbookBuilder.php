<?php

namespace App\Services\Ead;

use App\Models\EadFacility;
use App\Support\Ead\EadReference;
use App\Support\Ead\EadTemplateLayout;
use App\Support\Ead\XlsxCellWriter;
use RuntimeException;

/**
 * Fills EAD's blank MRV workbook for one facility and one calendar year:
 * sheet 1b (threshold / fully-electric explanation), 2c1 (identifiers and
 * contacts) and 2c2 (sector, products, estimated emissions, emission sources,
 * source streams, methane). That is the whole submission for a facility below
 * 25,000 tCO2e (TG FAQ Q8, Q15) and the start of the monitoring plan for one
 * above it. For a facility above it, or one whose full MRV has been saved,
 * EadFullMrvWriter also fills sheets 3d1 to 4J when the site holds the Full
 * MRV add-on for the year (EadFullMrvAccess); otherwise they are left as EAD
 * supplied them. Callers refuse an above-threshold site without it before
 * building, so a short-declaration-only workbook is never sent for one.
 *
 * EAD's illustrative rows (P01 "Refinery products", S01 "x", F01 "xyz" ...)
 * are cleared first so none of them can be submitted by mistake.
 */
class EadWorkbookBuilder
{
    private const PRODUCT_FIRST_ROW = 17;
    private const SOURCE_FIRST_ROW = 43;
    private const STREAM_FIRST_ROW = 75;

    private const CONTACT_ROWS = ['primary_contact' => 30, 'alternative_contact' => 38];

    /** Notes for the person downloading: what did not fit or was left out. */
    private array $warnings = [];

    public function __construct(
        protected EadFacilityService $facilities,
        protected EadFullMrvService $fullMrv,
        protected EadFullMrvWriter $fullWriter,
        protected EadFullMrvAccess $access,
    ) {}

    /**
     * @return array{bytes: string, warnings: string[]}
     */
    public function build(EadFacility $facility, array $emissions, string $templateBytes): array
    {
        $this->warnings = [];

        $check = EadTemplateLayout::inspect($templateBytes);
        if (!$check['ok']) {
            throw new RuntimeException('The uploaded template cannot be filled: ' . implode(' ', $check['errors']));
        }

        $book = XlsxCellWriter::open($templateBytes);
        $sheets = $check['sheets'];

        $this->fillGuidance($book, $sheets[EadTemplateLayout::GUIDANCE], $facility, $emissions);
        $this->fillIdentifiers($book, $sheets[EadTemplateLayout::IDENTIFIERS], $facility);
        $this->fillFacility($book, $sheets[EadTemplateLayout::FACILITY], $facility, $emissions);

        if (EadFullMrvService::applies($facility, $emissions)) {
            if ($facility->location && !$this->access->allows($facility->location, (int) $emissions['year'])) {
                $this->warnings[] = 'Sheets 3d1 to 4J were left as supplied: Full MRV is not added for this site and year.';
            } elseif (!$check['full_ok'] || !$facility->location) {
                $this->warnings[] = 'Sheets 3d1 to 4J were left as supplied: this template version lays them out differently ('
                    . implode(' ', $check['full_errors']) . ').';
            } else {
                $mrv = $this->fullMrv->forFacility($facility, $facility->location, $emissions);
                array_push($this->warnings, ...$this->fullWriter->fill($book, $sheets, $facility, $emissions, $mrv));
            }
        }

        return ['bytes' => $book->save(), 'warnings' => $this->warnings];
    }

    private function fillGuidance(XlsxCellWriter $book, string $sheet, EadFacility $facility, array $emissions): void
    {
        $book->setString($sheet, 'B39', $this->facilities->thresholdExplanation($facility, $emissions));
        $book->setString($sheet, 'B43', $this->facilities->electricExplanation($facility, $emissions));
    }

    private function fillIdentifiers(XlsxCellWriter $book, string $sheet, EadFacility $facility): void
    {
        $company = $facility->company;

        foreach ([
            'H5' => $company?->name,
            'H6' => $facility->group_parent,
            'H7' => $facility->facility_name,
            'H8' => $facility->economic_licence_no,
            'H9' => $facility->environmental_permit_no,
            'H10' => $facility->facility_address,
            'H11' => $facility->coordinates,
            'C16' => $facility->description,
        ] as $cell => $value) {
            $book->setString($sheet, $cell, $value);
        }

        foreach (self::CONTACT_ROWS as $field => $firstRow) {
            $contact = $facility->{$field} ?? [];
            $row = $firstRow;
            foreach (array_keys(EadReference::CONTACT_FIELDS) as $key) {
                $book->setString($sheet, 'H' . $row++, $contact[$key] ?? null);
            }
        }
    }

    private function fillFacility(XlsxCellWriter $book, string $sheet, EadFacility $facility, array $emissions): void
    {
        $this->clearExamples($book, $sheet);

        $book->setString($sheet, 'K10', $facility->business_sector);
        $book->setString($sheet, 'K11', $facility->business_sector === 'Other' ? $facility->business_sector_other : null);
        $book->setString($sheet, 'K12', $facility->primary_activity);

        $products = $this->fillProducts($book, $sheet, $facility);

        $book->setNumber($sheet, 'G30', round($emissions['total_tonnes'], 2));
        $book->setString($sheet, 'C33', $this->facilities->estimateJustification($facility, $emissions));

        $plan = EadStreamPlan::for($emissions);
        $this->fillSources($book, $sheet, $plan, count($products) === 1 ? 'P01' : null);
        $this->fillStreams($book, $sheet, $plan);

        $book->setBool($sheet, 'I69', $facility->methane_occurs);
    }

    private function clearExamples(XlsxCellWriter $book, string $sheet): void
    {
        $tables = [
            [self::PRODUCT_FIRST_ROW, EadReference::MAX_PRODUCTS],
            [self::SOURCE_FIRST_ROW, EadReference::MAX_SOURCES],
            [self::STREAM_FIRST_ROW, EadReference::MAX_STREAMS],
        ];

        foreach ($tables as [$first, $count]) {
            for ($row = $first; $row < $first + $count; $row++) {
                foreach (range('D', 'L') as $column) {
                    $book->clear($sheet, $column . $row);
                }
            }
        }
    }

    /** @return array<int, array> products written, P01 first */
    private function fillProducts(XlsxCellWriter $book, string $sheet, EadFacility $facility): array
    {
        $products = $facility->productRows();
        if (count($products) > EadReference::MAX_PRODUCTS) {
            $this->warnings[] = 'Only the first ' . EadReference::MAX_PRODUCTS . ' products fit in sheet 2c2.';
            $products = array_slice($products, 0, EadReference::MAX_PRODUCTS);
        }

        foreach ($products as $i => $product) {
            $row = self::PRODUCT_FIRST_ROW + $i;
            $book->setString($sheet, "D{$row}", $product['category'] ?? null);
            $book->setString($sheet, "E{$row}", $product['process'] ?? null);
            $book->setBool($sheet, "G{$row}", (bool) ($product['energy_emissions'] ?? true));
            $book->setBool($sheet, "H{$row}", (bool) ($product['process_emissions'] ?? false));
            $book->setNumber($sheet, "I{$row}", $this->number($product['capacity'] ?? null));
            $book->setString($sheet, "J{$row}", $product['capacity_unit'] ?? null);
            $book->setNumber($sheet, "K{$row}", $this->number($product['actual'] ?? null));
            $book->setString($sheet, "L{$row}", $product['actual_unit'] ?? null);
        }

        return $products;
    }

    /** One emission source row per MENetZero emission source, numbered by EadStreamPlan. */
    private function fillSources(XlsxCellWriter $book, string $sheet, array $plan, ?string $productId): void
    {
        if ($plan['sources_combined'] > 0) {
            $this->warnings[] = 'More than ' . EadReference::MAX_SOURCES . ' emission sources: the smallest were combined in S25.';
        }

        foreach ($plan['sources'] as $i => $source) {
            $row = self::SOURCE_FIRST_ROW + $i;
            $book->setString($sheet, "D{$row}", $source['name']);
            $book->setString($sheet, "E{$row}", $productId);
            $book->setString($sheet, "F{$row}", $source['ch4_tonnes'] > 0 ? 'CO2, CH4' : 'CO2');
            $book->setNumber($sheet, "G{$row}", round($source['total_tonnes'], 4));
            $book->setBool($sheet, "H{$row}", true);
            $book->setBool($sheet, "I{$row}", false);
            $book->setString($sheet, "J{$row}", EadReference::METHODOLOGY_CALCULATION);
        }
    }

    private function fillStreams(XlsxCellWriter $book, string $sheet, array $plan): void
    {
        if ($plan['streams_dropped'] > 0) {
            $this->warnings[] = (count($plan['streams']) + $plan['streams_dropped']) . ' source streams found; only the largest '
                . EadReference::MAX_STREAMS . ' fit in sheet 2c2.';
        }

        foreach ($plan['streams'] as $i => $stream) {
            $row = self::STREAM_FIRST_ROW + $i;
            $book->setString($sheet, "D{$row}", $stream['description']);
            $book->setString($sheet, "E{$row}", $stream['source_id']);
            $book->setString($sheet, "F{$row}", EadReference::STREAM_FUEL_COMBUSTED);
            $book->setNumber($sheet, "G{$row}", $stream['quantity'] !== null ? round($stream['quantity'], 2) : null);
            $book->setString($sheet, "H{$row}", $stream['unit']);
            $book->setString($sheet, "I{$row}", $stream['fuel']);
        }
    }

    private function number(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }
}
