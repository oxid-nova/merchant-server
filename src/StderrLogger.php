<?php

declare(strict_types=1);

namespace OxidNova\MerchantServer;

use Psr\Log\AbstractLogger;
use Stringable;
use Throwable;

/**
 * Writes each log line to the standard error output of the container. A line has the level, the message
 * and the class and message of an exception; never a request body or a key.
 */
final class StderrLogger extends AbstractLogger
{
    /**
     * @param array<array-key, mixed> $context
     */
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $replacements = [];
        foreach ($context as $name => $value) {
            if (is_scalar($value)) {
                $replacements['{' . $name . '}'] = (string) $value;
            }
        }
        $line = strtr((string) $message, $replacements);
        $failure = $context['exception'] ?? null;
        if ($failure instanceof Throwable) {
            $line .= ' ' . $failure::class . ': ' . $failure->getMessage();
        }
        error_log(sprintf('merchant-server %s: %s', is_scalar($level) ? (string) $level : 'log', $line));
    }
}
