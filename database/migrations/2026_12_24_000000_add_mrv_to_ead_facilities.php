<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The full monitoring plan (EAD workbook sheets 3d1 to 4J) for facilities at
 * or above 25,000 tCO2e: per source stream tiers and uncertainty, measuring
 * instruments, data gaps, responsibilities, QA procedures and mitigation
 * measures.
 *
 * One JSON column rather than six tables: every part is read and written
 * together, only for this export, and its shape follows EAD's template,
 * which changes between versions. Per-stream settings are keyed by
 * source|fuel|unit, not by the F01 position, because positions move when a
 * new fuel is recorded.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('ead_facilities', 'mrv')) {
            Schema::table('ead_facilities', function (Blueprint $table) {
                $table->json('mrv')->nullable()->after('estimate_justification');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ead_facilities', 'mrv')) {
            Schema::table('ead_facilities', function (Blueprint $table) {
                $table->dropColumn('mrv');
            });
        }
    }
};
