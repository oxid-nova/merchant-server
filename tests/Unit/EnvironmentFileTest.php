<?php

declare(strict_types=1);

namespace OxidNova\MerchantServer\Tests\Unit;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * ".env.dist" names exactly the variables that the application reads: its own code, its web server
 * configuration, its start script and the SDK.
 */
final class EnvironmentFileTest extends TestCase
{
    private const string VARIABLE = '/\b((?:PLATFORM|MERCHANT)_[A-Z][A-Z0-9_]+)\b/';

    public function testEnvironmentFileNamesExactlyTheVariablesThatAreRead(): void
    {
        $root = dirname(__DIR__, 2);
        $read = [];
        foreach (['src', 'bin', 'public', 'docker', 'vendor/oxid-nova/merchant-sdk/src'] as $folder) {
            $read = [...$read, ...$this->variablesIn($root . '/' . $folder)];
        }
        preg_match_all('/^([A-Z][A-Z0-9_]+)=/m', (string) file_get_contents($root . '/.env.dist'), $named);
        $read = array_values(array_unique($read));
        sort($read);
        sort($named[1]);

        self::assertSame($read, $named[1]);
    }

    public function testEnvironmentFileHoldsNoSecret(): void
    {
        $file = (string) file_get_contents(dirname(__DIR__, 2) . '/.env.dist');

        self::assertDoesNotMatchRegularExpression('/BEGIN [A-Z ]*PRIVATE KEY|[0-9a-f]{32,}/', $file);
    }

    /**
     * @return list<string>
     */
    private function variablesIn(string $folder): array
    {
        $found = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file instanceof SplFileInfo && $file->isFile()) {
                preg_match_all(self::VARIABLE, (string) file_get_contents($file->getPathname()), $matches);
                $found = [...$found, ...$matches[1]];
            }
        }

        return $found;
    }
}
