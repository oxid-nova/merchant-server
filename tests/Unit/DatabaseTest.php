<?php

declare(strict_types=1);

namespace OxidNova\MerchantServer\Tests\Unit;

use OxidNova\MerchantSdk\InvalidConfiguration;
use OxidNova\MerchantServer\Database;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The merchant application has its own database (architecture document, section 9.2). This example uses
 * PostgreSQL only (owner decision 2026-12-18).
 */
final class DatabaseTest extends TestCase
{
    public function testAddressOfThePostgresqlDatabaseIsReadFromTheUrl(): void
    {
        $database = Database::fromUrl('postgresql://merchant:made%20by%20test@merchant-db:5433/shop');

        self::assertSame('pgsql:host=merchant-db;port=5433;dbname=shop', $database->dsn);
    }

    public function testPortIsNotRequired(): void
    {
        self::assertSame(
            'pgsql:host=merchant-db;port=5432;dbname=shop',
            Database::fromUrl('postgresql://merchant:x@merchant-db/shop')->dsn,
        );
    }

    #[DataProvider('urlsThatAreNotValid')]
    public function testUrlThatIsNoPostgresqlAddressIsRefused(string $url): void
    {
        $this->expectException(InvalidConfiguration::class);
        $this->expectExceptionMessage('MERCHANT_DATABASE_URL');

        Database::fromUrl($url);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function urlsThatAreNotValid(): iterable
    {
        yield 'another engine' => ['mysql://merchant:x@merchant-db:3306/shop'];
        yield 'no database name' => ['postgresql://merchant:x@merchant-db:5432'];
        yield 'no user' => ['postgresql://merchant-db:5432/shop'];
        yield 'no URL' => ['shop'];
    }

    public function testEachConnectionIsNewAndTheTablesAreMadeOneTime(): void
    {
        $database = new Database('sqlite:' . tempnam(sys_get_temp_dir(), 'merchant'), '', '');

        $database->install();
        $database->install();

        self::assertNotSame($database->connect(), $database->connect());
        $tables = $database->connect()->prepare("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table'");
        $tables->execute();
        self::assertSame(2, (int) $tables->fetchColumn(), 'state_changes and sdk_processed_events');
    }
}
