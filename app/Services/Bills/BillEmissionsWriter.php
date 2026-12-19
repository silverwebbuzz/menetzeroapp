<?php

namespace App\Services\Bills;

use App\Models\BillUpload;
use App\Models\EmissionFactor;
use App\Models\EmissionSourceMaster;
use App\Models\Location;
use App\Models\MeasurementData;
use App\Services\EmissionCalculationService;
use App\Services\MeasurementService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Saves an approved bill into a company's emissions.
 *
 * Each calculated line becomes one measurement_data row, written the way the
 * Scope 1 & 2 bulk import writes one, against the factor the user saw on the
 * result screen. Reports therefore cannot tell a bill-entered row from a
 * typed one, except by additional_data.import_source.
 *
 * Lines with no factor (water, wastewater, unrecognised charges) are not
 * written; the result screen says so before the user approves.
 */
class BillEmissionsWriter
{
    public function __construct(
        private readonly EmissionCalculationService $calculator,
        private readonly MeasurementService $measurements,
    ) {
    }

    /** The calculated lines that approving would save. */
    public static function savableLines(?array $calculation): array
    {
        return array_values(array_filter(
            $calculation['lines'] ?? [],
            fn (array $line) => $line['status'] === 'calculated' && $line['co2e_kg'] !== null && !empty($line['factor']['id'])
        ));
    }

    /**
     * @return list<int> the measurement_data ids written
     */
    public function save(BillUpload $upload, Location $location, int $fiscalYear, int $userId): array
    {
        $lines = self::savableLines($upload->calculation);
        if ($lines === []) {
            throw new \InvalidArgumentException('Nothing on this bill can be saved as emissions. Check the lines above.');
        }

        $bill = $upload->data() ?? [];

        return DB::transaction(function () use ($upload, $location, $fiscalYear, $userId, $lines, $bill) {
            $measurement = $this->measurements->getOrCreateMeasurement($location->id, $fiscalYear, $userId);

            $ids = [];
            foreach ($lines as $line) {
                $ids[] = $this->writeLine($upload, $bill, $line, $measurement->id, $location->company_id, $userId)->id;
            }

            $this->measurements->updateMeasurementTotals($measurement->id);

            $upload->update([
                'location_id' => $location->id,
                'fiscal_year' => $fiscalYear,
                'saved_entry_ids' => $ids,
                'saved_at' => now(),
            ]);

            return $ids;
        });
    }

    private function writeLine(BillUpload $upload, array $bill, array $line, int $measurementId, int $companyId, int $userId): MeasurementData
    {
        $def = BillEmissionCalculator::CATEGORIES[$line['category']];
        $source = EmissionSourceMaster::where('quick_input_slug', $def['slug'])->where('is_active', true)->firstOrFail();
        $factor = EmissionFactor::findOrFail($line['factor']['id']);

        // Recalculated only to get the per-gas split; it is the same factor
        // and quantity, so the CO2e matches what the user approved.
        $calculation = $this->calculator->calculateCO2e((float) $line['calc_quantity'], $factor, $factor->unit);
        $gas = fn (string $key) => isset($calculation[$key]) && is_numeric($calculation[$key]) ? $calculation[$key] : null;

        $additional = array_filter([
            'import_source' => 'bill_upload',
            'bill_upload_id' => $upload->id,
            'supplier' => $bill['supplier_name'] ?? null,
            'account_number' => $bill['account_number'] ?? null,
            'period_start' => $bill['period_start'] ?? null,
            'period_end' => $bill['period_end'] ?? null,
            'as_billed' => $line['quantity'] !== null ? $line['quantity'] . ' ' . $line['unit'] : null,
            'fuel_category' => $factor->fuel_category,
            'energy_type' => $def['slug'] === 'heat-steam-cooling' ? 'Cooling' : null,
        ], fn ($v) => $v !== null && $v !== '');

        $period = implode(' to ', array_filter([$bill['period_start'] ?? null, $bill['period_end'] ?? null]));

        return MeasurementData::create([
            'measurement_id' => $measurementId,
            'emission_source_id' => $source->id,
            'field_name' => 'quick_input',
            'field_value' => (string) $line['calc_quantity'],
            'quantity' => $line['calc_quantity'],
            'unit' => $factor->unit,
            'calculated_co2e' => $calculation['co2e'] ?? $line['co2e_kg'],
            'co2_emissions' => $gas('co2'),
            'ch4_emissions' => $gas('ch4'),
            'n2o_emissions' => $gas('n2o'),
            'scope' => $source->scope,
            'scope2_method' => $source->scope === 'Scope 2' ? 'location' : null,
            'entry_date' => $this->entryDate($bill),
            'emission_factor_id' => $factor->id,
            'gwp_version_used' => $factor->gwp_version ?? 'AR6',
            'calculation_method' => $factor->calculation_method,
            'fuel_type' => $factor->fuel_type,
            'supporting_docs' => [$this->copyEvidence($upload, $companyId)],
            'additional_data' => $additional,
            'notes' => Str::limit(trim('From bill: ' . ($bill['supplier_name'] ?? $upload->original_name) . ($period !== '' ? ", {$period}" : '') . '. ' . ($line['description'] ?? '')), 1000),
            'created_by' => $userId,
        ]);
    }

    /**
     * A copy of the bill as the entry's supporting document, in the folder the
     * entry download route reads from. One copy per entry, because deleting an
     * entry deletes its documents and must not take another entry's evidence.
     */
    private function copyEvidence(BillUpload $upload, int $companyId): array
    {
        $extension = pathinfo($upload->path, PATHINFO_EXTENSION) ?: 'pdf';
        $path = "measurement-documents/{$companyId}/" . Str::uuid() . '.' . $extension;
        $contents = Storage::disk($upload->disk)->get($upload->path);
        if ($contents === null) {
            throw new \InvalidArgumentException('The original bill file is missing, so it cannot be attached as evidence. Please upload the bill again.');
        }
        Storage::disk('local')->put($path, $contents);

        return [
            'filename' => $upload->original_name,
            'path' => $path,
            'mime' => $upload->mime_type,
            'size' => $upload->size_bytes,
            'uploaded_at' => now()->toIso8601String(),
        ];
    }

    private function entryDate(array $bill): ?string
    {
        foreach (['period_end', 'issue_date', 'period_start'] as $field) {
            if (!empty($bill[$field])) {
                try {
                    return Carbon::parse($bill[$field])->toDateString();
                } catch (\Throwable) {
                    continue;
                }
            }
        }

        return null;
    }
}
