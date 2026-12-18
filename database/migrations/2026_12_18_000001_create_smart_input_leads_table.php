<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Visitors who try bill reading on the public /smart-inputs page.
 *
 * A lead is one email address: signing up again with the same email reuses
 * the row, so the two-bill allowance cannot be reset by filling in the form
 * twice. The OTP is stored hashed and only until it is used.
 *
 * Their bills go into bill_uploads like every other uploaded bill. "Remove"
 * on the page only sets removed_by_uploader_at: the visitor no longer sees
 * the bill, it still counts towards their allowance, and the file and what
 * was read from it are kept, as the consent text on the form says.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('smart_input_leads')) {
            Schema::create('smart_input_leads', function (Blueprint $table) {
                $table->id();
                $table->string('name', 191);
                $table->string('company_name', 191);
                $table->string('email', 191)->unique();
                $table->string('phone', 32)->nullable();

                $table->timestamp('email_verified_at')->nullable();
                $table->string('otp_hash', 255)->nullable();
                $table->timestamp('otp_expires_at')->nullable();
                $table->unsignedTinyInteger('otp_attempts')->default(0);
                $table->timestamp('otp_sent_at')->nullable();

                $table->timestamp('consent_at')->nullable();
                $table->string('ip', 45)->nullable();
                $table->string('user_agent', 255)->nullable();
                $table->string('utm_source', 100)->nullable();
                $table->string('utm_medium', 100)->nullable();
                $table->string('utm_campaign', 100)->nullable();
                $table->string('referrer', 255)->nullable();
                $table->timestamp('last_seen_at')->nullable();
                $table->timestamps();
            });
        }

        Schema::table('bill_uploads', function (Blueprint $table) {
            if (!Schema::hasColumn('bill_uploads', 'smart_input_lead_id')) {
                $table->foreignId('smart_input_lead_id')->nullable()->after('bill_test_link_id')
                    ->constrained('smart_input_leads')->nullOnDelete();
            }
            if (!Schema::hasColumn('bill_uploads', 'removed_by_uploader_at')) {
                $table->timestamp('removed_by_uploader_at')->nullable()->after('reviewed_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('bill_uploads', function (Blueprint $table) {
            if (Schema::hasColumn('bill_uploads', 'smart_input_lead_id')) {
                $table->dropConstrainedForeignId('smart_input_lead_id');
            }
            if (Schema::hasColumn('bill_uploads', 'removed_by_uploader_at')) {
                $table->dropColumn('removed_by_uploader_at');
            }
        });
        Schema::dropIfExists('smart_input_leads');
    }
};
