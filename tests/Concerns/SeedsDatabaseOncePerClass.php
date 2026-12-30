<?php

namespace Tests\Concerns;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use PHPUnit\Framework\Attributes\AfterClass;
use PHPUnit\Framework\Attributes\BeforeClass;

/**
 * RefreshDatabase for test classes whose tests all start from the same large demo data. The data is built
 * once for the class; each test then runs in a transaction that is rolled back, so it still starts clean.
 * The database is rebuilt before and after the class, so no other class sees the demo data.
 *
 * The class sets `protected string $seeder`, and `protected string $seedAt` when the data depends on today's date.
 */
trait SeedsDatabaseOncePerClass
{
    use RefreshDatabase;

    #[BeforeClass]
    #[AfterClass]
    public static function forgetMigratedDatabase(): void
    {
        RefreshDatabaseState::$migrated = false;
        RefreshDatabaseState::$inMemoryConnections = [];
    }

    protected function beforeRefreshingDatabase(): void
    {
        if (property_exists($this, 'seedAt')) {
            $this->travelTo($this->seedAt);
        }
    }
}
