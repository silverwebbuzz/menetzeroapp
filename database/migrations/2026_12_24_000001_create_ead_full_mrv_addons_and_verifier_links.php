<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Two EAD MRV features.
 *
 * ead_full_mrv_addons: the full monitoring plan (sheets 3d1 to 4J) for one
 * site and calendar year. A site at or above 25,000 tCO2e needs it before its
 * workbook can be downloaded or sent; below the threshold it is optional.
 * Bought by the company or by its consultant (paid_by_company_id is then the
 * agency), or granted by a super admin (granted_by_admin_id). One per site
 * and year: buying twice is refused before checkout.
 *
 * ead_verifier_links: read-only access for the accredited verifier EAD
 * requires from reporting year 2026. Like approvals, the link is the
 * credential and only its SHA-256 is stored. Every view and download is
 * logged in ead_verifier_link_events, so the operator can show who saw what.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ead_full_mrv_addons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained('locations')->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->decimal('amount', 10, 2)->default(0);
            $table->string('currency', 3)->default('AED');
            // purchase | consultant_purchase | admin_grant
            $table->string('source', 30);
            $table->foreignId('paid_by_company_id')->nullable()->constrained('companies')->nullOnDelete();
            // No foreign key, like bill_top_ups: payment_transactions' id type
            // differs between the squashed schema and older installs.
            $table->unsignedBigInteger('payment_transaction_id')->nullable();
            $table->unsignedBigInteger('granted_by_admin_id')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();

            $table->unique(['location_id', 'year']);
            $table->unique('payment_transaction_id');
        });

        Schema::create('ead_verifier_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained('locations')->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->char('token_hash', 64)->unique();
            $table->string('verifier_name');
            $table->string('verifier_email');
            $table->string('verifier_organisation')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('last_viewed_at')->nullable();
            $table->timestamps();

            $table->index(['location_id', 'year', 'id']);
        });

        Schema::create('ead_verifier_link_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ead_verifier_link_id')->constrained('ead_verifier_links')->cascadeOnDelete();
            // viewed | workbook | approved_workbook | evidence_pack
            $table->string('action', 30);
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ead_verifier_link_events');
        Schema::dropIfExists('ead_verifier_links');
        Schema::dropIfExists('ead_full_mrv_addons');
    }
};
