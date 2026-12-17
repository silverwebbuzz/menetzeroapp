<?php

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    // Every test here reads or writes the database, which RefreshDatabase
    // rebuilds from database/schema/mysql-schema.sql.
    use RefreshDatabase;
}
