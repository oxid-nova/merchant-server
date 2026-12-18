<?php

declare(strict_types=1);

namespace OxidNova\MerchantServer\Tests\Support;

use Psr\Log\AbstractLogger;
use Stringable;

/**
 * Keeps the log lines for a test.
 */
final class RecordingLogger extends AbstractLogger
{
    /** @var list<string> level and message of each line */
    public array $lines = [];

    /**
     * @param array<array-key, mixed> $context
     */
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $this->lines[] = (is_scalar($level) ? (string) $level : '') . ': ' . $message;
    }
}
