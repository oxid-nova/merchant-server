<?php

declare(strict_types=1);

namespace OxidNova\MerchantServer\StateLog;

/**
 * The domain of an e-mail address: the part that the application shows and logs.
 */
final readonly class EmailDomain
{
    /**
     * @return string|null the domain in small letters; null when the value is no e-mail address
     */
    public static function from(mixed $email): ?string
    {
        if (!is_string($email) || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }

        return strtolower(substr($email, (int) strrpos($email, '@') + 1));
    }
}
