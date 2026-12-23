<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Abu Dhabi EAD Facility-Level MRV, phases 1 and 2.
 *
 * ead_facilities holds what EAD's workbook asks about a site that our
 * locations table does not: permit and licence numbers, coordinates, sector,
 * products, contacts. EAD reports per geographically separate site, so one
 * row per location (unique location_id), not per company. The emissions
 * themselves are never stored here; they are read from measurement_data each
 * time the workbook is built, so the two cannot drift apart.
 *
 * ead_template_uploads keeps the blank EAD workbook each company uploads. The
 * template is marked confidential by EAD and is not shipped with the app; we
 * only fill in the copy the operator downloaded from facilitymrv.ead.ae.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ead_facilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('location_id')->unique()->constrained('locations')->cascadeOnDelete();

            // Sheet 2c1 (a): identifiers.
            $table->string('facility_name')->nullable();
            $table->string('group_parent')->nullable();
            $table->string('economic_licence_no', 100)->nullable();
            $table->string('environmental_permit_no', 100)->nullable();
            $table->string('facility_address', 500)->nullable();
            $table->string('coordinates', 100)->nullable();
            // Sheet 2c1 (b).
            $table->text('description')->nullable();

            // Ours, not the template's: decides which explanation 1b gets.
            $table->string('covered_sector', 30)->nullable();
            $table->string('operational_status', 30)->nullable();
            $table->date('operations_started_on')->nullable();

            // Sheet 2c2 (a), (b), (d).
            $table->string('business_sector', 60)->nullable();
            $table->string('business_sector_other')->nullable();
            $table->string('primary_activity', 100)->nullable();
            $table->json('products')->nullable();
            $table->boolean('methane_occurs')->nullable();

            // Sheet 2c1 contacts.
            $table->json('primary_contact')->nullable();
            $table->json('alternative_contact')->nullable();

            // Free-text overrides; blank means "use the generated text".
            $table->text('threshold_explanation')->nullable();
            $table->text('electric_explanation')->nullable();
            $table->text('estimate_justification')->nullable();

            $table->timestamps();
            $table->index('company_id');
        });

        Schema::create('ead_template_uploads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('disk', 30)->default('local');
            $table->string('path');
            $table->string('original_name');
            $table->unsignedInteger('size_bytes');
            $table->char('sha256', 64);
            $table->timestamps();
            $table->index(['company_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ead_template_uploads');
        Schema::dropIfExists('ead_facilities');
    }
};
