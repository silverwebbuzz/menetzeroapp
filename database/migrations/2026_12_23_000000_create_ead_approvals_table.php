<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Operator sign-off on an EAD MRV workbook before it goes to EAD.
 *
 * EAD holds the operator, not the consultant, responsible for the report
 * (Technical Guidance s.5), and most consultant-managed clients have no login
 * of their own. So approval is by link: the person named here opens
 * /ead-approval/{token}, reviews the exact workbook stored at request time
 * (workbook_path) and approves or declines by typing their name.
 *
 * data_hash fingerprints the facility details, the emissions and the
 * template at request time. If any of them changes afterwards the approval
 * is shown as out of date: what was approved is no longer what would be sent.
 * Only the token's SHA-256 is stored; the link itself is shown once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ead_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained('locations')->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->char('token_hash', 64)->unique();

            $table->string('approver_name');
            $table->string('approver_email');
            $table->string('approver_job_title')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at');

            $table->string('workbook_disk', 30)->default('local');
            $table->string('workbook_path');
            $table->char('workbook_sha256', 64);
            $table->char('data_hash', 64);
            $table->decimal('total_tonnes', 14, 4);

            // pending | approved | declined | cancelled
            $table->string('status', 20)->default('pending');
            $table->timestamp('decided_at')->nullable();
            $table->string('decided_name')->nullable();
            $table->text('decision_note')->nullable();
            $table->string('decided_ip', 45)->nullable();
            $table->string('decided_user_agent', 500)->nullable();

            $table->timestamps();
            $table->index(['location_id', 'year', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ead_approvals');
    }
};
