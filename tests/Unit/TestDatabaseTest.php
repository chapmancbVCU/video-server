<?php
namespace Tests\Unit;
use Core\Lib\Utilities\Env;
use PHPUnit\Framework\TestCase;

/**
 * Confirms tests can't use the application's real database.
 */
class TestDatabaseTest extends TestCase {
    public function test_database_is_in_memory(): void {
        $this->assertSame('sqlite', Env::get('DB_CONNECTION'));
        $this->assertSame(':memory:', Env::get('DB_DATABASE'));
    }
}
