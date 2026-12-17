<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Make client_subscriptions.active_company_key VIRTUAL instead of STORED, so
 * the schema baseline can be loaded into an empty database again.
 *
 * The column exists to enforce one active subscription per company (unique
 * index company_one_active_subscription). company_id also has an
 * ON DELETE CASCADE foreign key, and OrganisationDeletionService relies on that
 * cascade to remove a deleted company's subscriptions.
 *
 * MariaDB refuses a cascading foreign key on a column that a STORED generated
 * column is built from. Production only got both because the generated column
 * was added after the key; a fresh load of mysql-schema.sql creates the column
 * first and fails at the key, so no new server or test database could be built.
 * A VIRTUAL column has no such restriction, and its unique index enforces the
 * same rule -- checked on MariaDB 10.9.8, the production version.
 *
 * One ALTER, so uniqueness is never dropped while the column is rebuilt.
 *
 * After this runs on production, regenerate the baseline with
 * `php artisan schema:dump` and commit it: that is what makes fresh loads work.
 */
return new class extends Migration
{
    private const EXPRESSION = "if(`status` = 'active',`company_id`,NULL)";

    public function up(): void
    {
        if ($this->generation() !== 'STORED GENERATED') {
            return;
        }

        DB::statement('ALTER TABLE `client_subscriptions`
            DROP INDEX `company_one_active_subscription`,
            DROP COLUMN `active_company_key`,
            ADD COLUMN `active_company_key` bigint(20) UNSIGNED GENERATED ALWAYS AS ('.self::EXPRESSION.') VIRTUAL,
            ADD UNIQUE KEY `company_one_active_subscription` (`active_company_key`)');
    }

    public function down(): void
    {
        if ($this->generation() !== 'VIRTUAL GENERATED') {
            return;
        }

        // Works on a database where the foreign key already exists, as on
        // production; it brings back the state a fresh load cannot rebuild.
        DB::statement('ALTER TABLE `client_subscriptions`
            DROP INDEX `company_one_active_subscription`,
            DROP COLUMN `active_company_key`,
            ADD COLUMN `active_company_key` bigint(20) UNSIGNED GENERATED ALWAYS AS ('.self::EXPRESSION.') STORED,
            ADD UNIQUE KEY `company_one_active_subscription` (`active_company_key`)');
    }

    private function generation(): ?string
    {
        return DB::table('information_schema.COLUMNS')
            ->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', 'client_subscriptions')
            ->where('COLUMN_NAME', 'active_company_key')
            ->value('EXTRA');
    }
};
