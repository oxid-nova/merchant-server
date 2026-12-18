<?php

declare(strict_types=1);

namespace OxidNova\MerchantServer\Tests\Support;

use OxidNova\MerchantServer\Database;
use PDO;
use RuntimeException;

/**
 * The databases of the tests: SQLite in memory for the unit tests, and the engine that DATABASE_URL names
 * for the integration tests.
 */
final class TestDatabase
{
    private const array DRIVERS = ['mysql' => 'mysql', 'postgresql' => 'pgsql'];

    public static function inMemory(): Database
    {
        return new Database('sqlite::memory:', '', '');
    }

    public static function ofEnvironment(): Database
    {
        $url = getenv('DATABASE_URL');
        $parts = is_string($url) ? parse_url($url) : false;
        $driver = self::DRIVERS[is_array($parts) ? ($parts['scheme'] ?? '') : ''] ?? null;
        if (!is_array($parts) || $driver === null) {
            throw new RuntimeException('DATABASE_URL must name a MySQL or a PostgreSQL database for the tests.');
        }
        $dsn = sprintf(
            '%s:host=%s;port=%d;dbname=%s',
            $driver,
            $parts['host'] ?? '',
            $parts['port'] ?? 0,
            ltrim($parts['path'] ?? '', '/'),
        );

        return new Database($dsn, $parts['user'] ?? '', $parts['pass'] ?? '');
    }

    public static function clean(PDO $connection): void
    {
        $connection->exec('DELETE FROM state_changes');
        $connection->exec('DELETE FROM sdk_processed_events');
    }
}
