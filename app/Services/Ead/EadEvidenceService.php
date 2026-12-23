<?php

namespace App\Services\Ead;

use App\Models\BillUpload;
use App\Models\Location;
use App\Services\GhgReportService;
use Illuminate\Support\Facades\Storage;

/**
 * The records behind one facility's EAD figure: each counted entry, the
 * document attached to it, and what to check.
 *
 * EAD accepts invoices as both the measurement system and the evidence for
 * fuel quantities (TG FAQ), and the operator must keep them for five years and
 * produce them if EAD or a verifier asks. A fuel invoice read with Upload bill
 * arrives here already attached to its entry; typed entries carry whatever the
 * user attached. Coverage is weighted by tonnes, because a missing invoice for
 * the main fuel matters more than one for a small top-up.
 */
class EadEvidenceService
{
    public function __construct(
        protected EadEmissionsService $emissions,
    ) {}

    public function forLocation(Location $location, int $year): array
    {
        $counted = array_values(array_filter(
            $this->emissions->countedEntries($location, $year),
            fn (array $e) => $e['co2_kg'] + $e['ch4_kg'] > 0
        ));

        $billIds = collect($counted)
            ->map(fn (array $e) => $e['row']->additional_data['bill_upload_id'] ?? null)
            ->filter()
            ->unique()
            ->all();
        $bills = $billIds
            ? BillUpload::whereIn('id', $billIds)->where('company_id', $location->company_id)->get()->keyBy('id')
            : collect();

        // Same rule as the entry download: only this company's folder, and the file must still be there.
        $prefix = "measurement-documents/{$location->company_id}/";
        $disk = Storage::disk('local');

        $entries = [];
        $totalKg = 0.0;
        $coveredKg = 0.0;

        foreach ($counted as $entry) {
            $row = $entry['row'];
            $kg = $entry['co2_kg'] + $entry['ch4_kg'];
            $extra = is_array($row->additional_data) ? $row->additional_data : [];

            $documents = [];
            $lost = [];
            foreach ((array) ($row->supporting_docs ?? []) as $index => $doc) {
                if (!is_array($doc) || empty($doc['path'])) {
                    continue;
                }
                $filename = $doc['filename'] ?? basename($doc['path']);
                if (str_starts_with($doc['path'], $prefix) && $disk->exists($doc['path'])) {
                    $documents[] = ['index' => $index, 'filename' => $filename, 'path' => $doc['path']];
                } else {
                    $lost[] = $filename;
                }
            }

            $bill = isset($extra['bill_upload_id']) ? $bills->get($extra['bill_upload_id']) : null;
            $billData = $bill?->data() ?? [];
            $period = $this->emissions->periodOf($row);

            $warnings = [];
            if ($entry['share'] < 1) {
                $warnings[] = sprintf(
                    '%s runs outside %d; %s%% of it is counted in %d.',
                    $bill ? 'Invoice period' : 'Recorded period',
                    $year,
                    rtrim(rtrim(number_format($entry['share'] * 100, 1), '0'), '.'),
                    $year,
                );
            }
            foreach ($lost as $filename) {
                $warnings[] = "The attached file {$filename} can no longer be found; attach it again.";
            }
            if ($row->quantity === null) {
                $warnings[] = 'No quantity recorded, so the fuel amount cannot be checked against an invoice.';
            }

            $totalKg += $kg;
            if ($documents) {
                $coveredKg += $kg;
            }

            $entries[] = [
                'id' => $row->id,
                'date' => $row->entry_date?->toDateString(),
                'period' => $period ? $period[0]->toDateString() . ' to ' . $period[1]->toDateString() : null,
                'source' => $row->emissionSource->name ?? 'Unnamed source',
                'fuel' => trim((string) $row->fuel_type) ?: ($row->emissionSource->name ?? ''),
                'quantity' => $row->quantity !== null ? (float) $row->quantity : null,
                'unit' => (string) $row->unit,
                'share' => round($entry['share'], 4),
                'tonnes' => GhgReportService::kgToTonnes($kg),
                'co2_tonnes' => GhgReportService::kgToTonnes($entry['co2_kg']),
                'ch4_tonnes' => GhgReportService::kgToTonnes($entry['ch4_kg']),
                'factor' => $this->emissions->referenceOf($row),
                'documents' => $documents,
                'from_bill' => $bill !== null,
                'supplier' => $billData['supplier_name'] ?? ($extra['supplier'] ?? null),
                'invoice_number' => ($billData['invoice_number'] ?? '') ?: null,
                'notes' => $row->notes,
                'warnings' => $warnings,
            ];
        }

        $withDocument = count(array_filter($entries, fn ($e) => $e['documents'] !== []));

        return [
            'year' => $year,
            'entries' => $entries,
            'counts' => [
                'entries' => count($entries),
                'with_document' => $withDocument,
                'missing' => count($entries) - $withDocument,
                'from_bill' => count(array_filter($entries, fn ($e) => $e['from_bill'])),
                'warnings' => count(array_filter($entries, fn ($e) => $e['warnings'] !== [])),
            ],
            'coverage_percent' => $totalKg > 0 ? round($coveredKg / $totalKg * 100, 1) : null,
        ];
    }
}
