<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bills uploaded for AI reading, and the no-login links a client tests it with.
 *
 * Every upload is kept -- the original file, what the model read, what the
 * reviewer corrected it to, and the cost -- so the corrected rows become the
 * test set for comparing models and prompts later. Deleting a test link
 * therefore keeps its uploads (nullOnDelete), and nothing here deletes files.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('bill_test_links')) {
            Schema::create('bill_test_links', function (Blueprint $table) {
                $table->id();
                $table->string('name', 191);
                $table->string('token', 64)->unique();
                $table->unsignedSmallInteger('daily_limit')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamp('last_used_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('bill_uploads')) {
            Schema::create('bill_uploads', function (Blueprint $table) {
                $table->id();
                $table->foreignId('bill_test_link_id')->nullable()->constrained('bill_test_links')->nullOnDelete();

                $table->string('original_name', 255);
                $table->string('disk', 20);
                $table->string('path', 255);
                $table->string('mime_type', 100);
                $table->unsignedInteger('size_bytes');
                $table->char('sha256', 64)->index();
                $table->string('uploaded_by', 191)->nullable();
                $table->string('uploader_ip', 45)->nullable();

                // pending -> extracted | failed -> approved | rejected
                $table->string('status', 20)->default('pending')->index();
                $table->json('extraction')->nullable();
                $table->json('reviewed_data')->nullable();
                $table->json('calculation')->nullable();
                $table->text('error')->nullable();

                $table->string('model', 64)->nullable();
                $table->unsignedInteger('input_tokens')->nullable();
                $table->unsignedInteger('output_tokens')->nullable();
                $table->unsignedInteger('cache_write_tokens')->nullable();
                $table->unsignedInteger('cache_read_tokens')->nullable();
                $table->decimal('cost_usd', 10, 6)->nullable();
                $table->unsignedInteger('duration_ms')->nullable();
                $table->timestamp('extracted_at')->nullable();

                $table->string('reviewer_name', 191)->nullable();
                $table->text('review_notes')->nullable();
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bill_uploads');
        Schema::dropIfExists('bill_test_links');
    }
};
