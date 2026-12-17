<?php

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    // Here rather than in each test: a trait used by the test class would
    // shadow migrateFreshUsing() below.
    use RefreshDatabase {
        migrateFreshUsing as defaultMigrateFreshUsing;
    }

    /**
     * database/schema/mysql-schema.sql does not load into an empty database:
     * client_subscriptions.company_id carries both an ON DELETE CASCADE foreign
     * key and the stored generated column active_company_key, which MySQL and
     * MariaDB refuse together. Until a migration fixes that, TEST_SCHEMA_PATH
     * can point at a locally patched copy of the dump.
     */
    protected function migrateFreshUsing()
    {
        $options = $this->defaultMigrateFreshUsing();

        if ($schema = getenv('TEST_SCHEMA_PATH')) {
            $options['--schema-path'] = $schema;
        }

        return $options;
    }
}
