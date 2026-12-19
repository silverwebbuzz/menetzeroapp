<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bills uploaded inside the app, and the extra bills a company can buy.
 *
 * An in-app bill belongs to a company. Approving it writes ordinary
 * measurement_data rows for the location and fiscal year the user picks;
 * saved_entry_ids records which rows, so the bill can link to them and cannot
 * be saved twice. Like every other bill the upload row and file are kept when
 * the company is deleted (company_id is nulled), as for the demo leads.
 *
 * bill_top_ups holds bills bought on top of the package allowance. A pack is
 * valid until the subscription term it was bought in ends.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bill_uploads', function (Blueprint $table) {
            if (!Schema::hasColumn('bill_uploads', 'company_id')) {
                $table->foreignId('company_id')->nullable()->after('smart_input_lead_id')
                    ->constrained('companies')->nullOnDelete();
            }
            if (!Schema::hasColumn('bill_uploads', 'user_id')) {
                $table->foreignId('user_id')->nullable()->after('company_id')
                    ->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('bill_uploads', 'location_id')) {
                $table->foreignId('location_id')->nullable()->after('user_id')
                    ->constrained('locations')->nullOnDelete();
            }
            if (!Schema::hasColumn('bill_uploads', 'fiscal_year')) {
                $table->unsignedSmallInteger('fiscal_year')->nullable()->after('location_id');
            }
            if (!Schema::hasColumn('bill_uploads', 'saved_entry_ids')) {
                $table->json('saved_entry_ids')->nullable()->after('calculation');
            }
            if (!Schema::hasColumn('bill_uploads', 'saved_at')) {
                $table->timestamp('saved_at')->nullable()->after('reviewed_at');
            }
        });

        if (!Schema::hasTable('bill_top_ups')) {
            Schema::create('bill_top_ups', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->unsignedInteger('bills');
                $table->decimal('amount', 10, 2)->default(0);
                $table->string('currency', 3)->default('AED');
                // Null for packs granted by an admin rather than bought.
                $table->unsignedBigInteger('payment_transaction_id')->nullable()->unique();
                $table->timestamp('expires_at')->nullable();
                $table->string('note', 255)->nullable();
                $table->timestamps();

                $table->index(['company_id', 'expires_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bill_top_ups');

        Schema::table('bill_uploads', function (Blueprint $table) {
            foreach (['company_id', 'user_id', 'location_id'] as $column) {
                if (Schema::hasColumn('bill_uploads', $column)) {
                    $table->dropConstrainedForeignId($column);
                }
            }
            foreach (['fiscal_year', 'saved_entry_ids', 'saved_at'] as $column) {
                if (Schema::hasColumn('bill_uploads', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
