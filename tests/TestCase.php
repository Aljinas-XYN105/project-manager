<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    // Runs before RefreshDatabase, which drops every table of whatever database is configured.
    protected function setUpTraits()
    {
        if (config('database.connections.'.config('database.default').'.database') !== 'project_management_test') {
            throw new RuntimeException('Tests only run against the project_management_test database.');
        }

        return parent::setUpTraits();
    }
}
