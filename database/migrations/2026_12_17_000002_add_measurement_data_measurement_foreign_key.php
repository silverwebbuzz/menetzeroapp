<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * measurement_data.measurement_id -> measurements.id, ON DELETE CASCADE.
 *
 * measurements already cascade from locations (and locations from companies),
 * but measurement_data had no key at all, so every company, location or user
 * deletion left its entries behind: 1,737 of them on production by 2026-12-17.
 * They are unreachable -- reports read through measurements -- but they are
 * client data that should have gone with the client.
 *
 * The key cannot be added while orphans exist, and this migration will not
 * delete data on its own. Remove them first, after reviewing the dry run:
 *
 *   php artisan organisations:cleanup-orphans
 *   php artisan organisations:cleanup-orphans --force
 */
return new class extends Migration
{
    private const KEY = 'measurement_data_measurement_id_foreign';

    public function up(): void
    {
        if ($this->keyExists()) {
            return;
        }

        $orphans = DB::table('measurement_data')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('measurements')->whereColumn('measurements.id', 'measurement_data.measurement_id'))
            ->count();

        if ($orphans > 0) {
            throw new RuntimeException(
                "{$orphans} measurement_data rows point at deleted measurements. "
                .'Run `php artisan organisations:cleanup-orphans` (dry run), then with --force, and migrate again.'
            );
        }

        Schema::table('measurement_data', function (Blueprint $table) {
            $table->foreign('measurement_id', self::KEY)->references('id')->on('measurements')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        if (!$this->keyExists()) {
            return;
        }

        Schema::table('measurement_data', function (Blueprint $table) {
            $table->dropForeign(self::KEY);
        });
    }

    private function keyExists(): bool
    {
        return DB::table('information_schema.TABLE_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', 'measurement_data')
            ->where('CONSTRAINT_NAME', self::KEY)
            ->exists();
    }
};
