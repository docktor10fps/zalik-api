<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->emulateMySqlFunctionsOnSqlite();
    }

    /**
     * The application runs on MySQL, the test suite on in-memory SQLite (see phpunit.xml).
     * Stats use TIMESTAMPDIFF(SECOND, from, to), which SQLite does not have, so the query is
     * rewritten to the equivalent strftime arithmetic before it is executed. On MySQL nothing changes.
     */
    private function emulateMySqlFunctionsOnSqlite(): void
    {
        $connection = DB::connection();

        if ($connection->getDriverName() !== 'sqlite') {
            return;
        }

        $connection->beforeExecuting(function (string &$query): void {
            $query = preg_replace(
                '/TIMESTAMPDIFF\(\s*SECOND\s*,\s*(\w+)\s*,\s*(\w+)\s*\)/i',
                "(CAST(strftime('%s', $2) AS INTEGER) - CAST(strftime('%s', $1) AS INTEGER))",
                $query,
            );
        });
    }
}
