<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The few things an ISO 14064-1:2018 report needs that the GHG Protocol
 * inventory does not already store (clause 9.3). Everything else the ISO
 * report shows -- boundary, base year, recalculation policy, GWP, Scope 3
 * exclusions -- is read from the existing columns, so one set of settings
 * drives both reports.
 *
 * All nullable: the ISO report still renders without them and lists what is
 * missing, the same way the other framework reports do.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'iso_intended_use',
        'iso_responsible_person',
        'iso_verification_status',
        'iso_verifier',
        'iso_significance_criteria',
        'iso_activity_uncertainty_percent',
        'iso_uncertainty_notes',
    ];

    public function up(): void
    {
        if (Schema::hasColumn('company_reporting_settings', 'iso_intended_use')) {
            return;
        }

        Schema::table('company_reporting_settings', function (Blueprint $table) {
            $table->text('iso_intended_use')->nullable()->after('scope3_category_policy');
            $table->string('iso_responsible_person', 191)->nullable()->after('iso_intended_use');
            $table->string('iso_verification_status', 20)->nullable()->after('iso_responsible_person');
            $table->string('iso_verifier', 191)->nullable()->after('iso_verification_status');
            $table->text('iso_significance_criteria')->nullable()->after('iso_verifier');
            $table->decimal('iso_activity_uncertainty_percent', 5, 2)->nullable()->after('iso_significance_criteria');
            $table->text('iso_uncertainty_notes')->nullable()->after('iso_activity_uncertainty_percent');
        });
    }

    public function down(): void
    {
        Schema::table('company_reporting_settings', function (Blueprint $table) {
            $table->dropColumn(self::COLUMNS);
        });
    }
};
