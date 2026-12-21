<?php

use App\Support\JsonField;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * District cooling by emirate and year, derived from the grid factor.
 *
 * A chilled-water plant runs on grid electricity, so the GHG Protocol Scope 2
 * Guidance (Appendix A) takes the electricity factor divided by the plant's
 * efficiency. UAE plants use 0.9-1.0 kWh of electricity per ton-hour of
 * cooling (Empower), so 0.95:
 *
 *   kg CO2e per ton-hour       = 0.95 x grid factor
 *   kg CO2e per kWh of cooling = that / 3.5168525
 *
 * What it replaces:
 *  - 10011, 0.549 per kWh, is higher than the grid factor itself. A chiller
 *    delivers about 3.7 kWh of cooling per kWh of electricity, so this
 *    overstated cooling roughly five times. Bills in ton-hours were converted
 *    to kWh and hit it too.
 *  - 10010, 0.432 per "RT". RT is capacity; the quantity is ton-hours. The
 *    value is kept as the fallback for emirates without a grid series, under
 *    the right unit and with a matching per-kWh row.
 *
 * Both are deactivated, not deleted: saved entries still point at them, and
 * this migration changes no entry. `emissions:recalculate` (dry run) shows
 * what the new factors would do to them.
 *
 * emission_factors.id has no AUTO_INCREMENT in this schema, so ids are assigned
 * from the current maximum rather than hard-coded.
 */
return new class extends Migration
{
    private const REFERENCE_PREFIX = 'District cooling:';
    private const KWH_PER_TON_HOUR = 0.95;
    private const COOLING_KWH_PER_TON_HOUR = 3.5168525;

    // Region => [publisher, [year => grid kg per kWh]], as loaded by the EWEC
    // and DEWA migrations.
    private const GRID = [
        'Dubai' => ['DEWA Sustainability Report 2025', [
            2021 => 0.4293, 2022 => 0.4035, 2023 => 0.3979, 2024 => 0.4045, 2025 => 0.3833,
        ]],
        'Abu Dhabi' => ['EWEC Statistical Report 2025, CO2 only', [
            2021 => 0.231, 2022 => 0.251, 2023 => 0.227, 2024 => 0.243, 2025 => 0.187,
        ]],
    ];

    private const LEGACY_RT_ID = 10010;
    private const LEGACY_KWH_ID = 10011;

    public function up(): void
    {
        $legacy = DB::table('emission_factors')
            ->where('id', self::LEGACY_RT_ID)
            ->where('fuel_type', 'Cooling')
            ->where('region', 'UAE')
            ->first();

        // A database built from the schema alone has no factor data; nothing to do.
        if (!$legacy) {
            return;
        }

        $sourceId = $legacy->emission_source_id;

        if ($this->newRows($sourceId)->exists()) {
            return;
        }

        DB::transaction(function () use ($legacy, $sourceId) {
            $nextId = (int) DB::table('emission_factors')->lockForUpdate()->max('id') + 1;
            $rows = [];

            foreach (self::GRID as $region => [$publisher, $series]) {
                foreach ($series as $year => $grid) {
                    $reference = sprintf(
                        '%s 0.95 kWh/TRh (Empower 0.9-1.0; method: GHG Protocol Scope 2 Guidance App. A) x %s grid %s kg/kWh, %d (%s).',
                        self::REFERENCE_PREFIX, $region, $grid, $year, $publisher
                    );
                    $rows[] = [$region, $year, $year, self::KWH_PER_TON_HOUR * $grid, $reference, 'Location-based: cooling x 0.95 kWh/TRh x grid emission factor'];
                }
            }

            $legacyValue = (float) ($legacy->total_co2e_factor ?? $legacy->factor_value);
            $rows[] = ['UAE', $legacy->valid_from, null, $legacyValue,
                mb_substr(self::REFERENCE_PREFIX . ' UAE average, ' . $legacy->source_reference, 0, 255),
                'Location-based: cooling x UAE average cooling factor'];

            foreach ($rows as [$region, $from, $to, $perTonHour, $reference, $method]) {
                foreach (['TRh' => $perTonHour, 'kWh' => $perTonHour / self::COOLING_KWH_PER_TON_HOUR] as $unit => $value) {
                    $value = number_format($value, 6, '.', '');
                    DB::table('emission_factors')->insert([
                        'id' => $nextId++,
                        'emission_source_id' => $sourceId,
                        'factor_value' => $value,
                        'total_co2e_factor' => $value,
                        'unit' => $unit,
                        'fuel_type' => 'Cooling',
                        'region' => $region,
                        'valid_from' => $from,
                        'valid_to' => $to,
                        'is_active' => true,
                        'is_default' => true,
                        'priority' => $legacy->priority ?? 0,
                        'source_standard' => 'UAE',
                        'source_reference' => $reference,
                        'gwp_version' => $legacy->gwp_version,
                        'calculation_method' => $method,
                        'description' => "{$region} district cooling, per " . ($unit === 'TRh' ? 'ton-hour' : 'kWh of cooling delivered') . ($to ? ", {$to}" : ''),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            DB::table('emission_factors')
                ->whereIn('id', [self::LEGACY_RT_ID, self::LEGACY_KWH_ID])
                ->where('fuel_type', 'Cooling')
                ->update(['is_active' => false, 'updated_at' => now()]);

            $this->relabelOptions($sourceId, 'RT', 'TRh', 'TRh (ton-hours of cooling)');
        });
    }

    public function down(): void
    {
        $sourceId = DB::table('emission_factors')->where('id', self::LEGACY_RT_ID)->value('emission_source_id');
        if (!$sourceId) {
            return;
        }

        DB::transaction(function () use ($sourceId) {
            $ids = $this->newRows($sourceId)->pluck('id');

            // Entries saved against these rows would lose their factor, so
            // refuse rather than orphan them.
            if (DB::table('measurement_data')->whereIn('emission_factor_id', $ids)->exists()) {
                throw new RuntimeException('Entries reference the district cooling factors by emirate, so they cannot be removed.');
            }

            if ($ids->isEmpty()) {
                return;
            }

            DB::table('emission_factors')->whereIn('id', $ids)->delete();
            DB::table('emission_factors')
                ->whereIn('id', [self::LEGACY_RT_ID, self::LEGACY_KWH_ID])
                ->where('fuel_type', 'Cooling')
                ->update(['is_active' => true]);

            $this->relabelOptions($sourceId, 'TRh', 'RT', 'RT');
        });
    }

    private function newRows(int $sourceId)
    {
        return DB::table('emission_factors')
            ->where('emission_source_id', $sourceId)
            ->where('fuel_type', 'Cooling')
            ->where('source_reference', 'like', self::REFERENCE_PREFIX . '%');
    }

    /** Swap one choice in the form's unit list; options may be strings or value/label pairs. */
    private function relabelOptions(int $sourceId, string $from, string $to, string $label): void
    {
        $fields = DB::table('emission_source_form_fields')
            ->where('emission_source_id', $sourceId)
            ->whereIn('field_name', ['unit_of_measure', 'unit'])
            ->whereNotNull('field_options')
            ->get(['id', 'field_options']);

        foreach ($fields as $field) {
            $options = JsonField::decode($field->field_options);
            $changed = false;

            foreach ($options as $i => $option) {
                if ((is_array($option) ? ($option['value'] ?? null) : $option) === $from) {
                    $options[$i] = ['value' => $to, 'label' => $label];
                    $changed = true;
                }
            }

            if ($changed) {
                DB::table('emission_source_form_fields')->where('id', $field->id)
                    ->update(['field_options' => json_encode($options, JSON_UNESCAPED_UNICODE)]);
            }
        }
    }
};
