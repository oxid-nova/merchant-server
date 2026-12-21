<?php

declare(strict_types=1);

namespace OxidNova\MerchantServer\Tests\Support;

use Nyholm\Psr7\ServerRequest;
use OxidNova\MerchantSdk\Event\Event;
use OxidNova\MerchantSdk\Event\SigningKeys;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Events "plugin.state_changed@1" and "customer.created@1" as the platform sends them, and the signing key
 * of the module for the tests (made for each test).
 */
final class Events implements SigningKeys
{
    public const string PLUGIN_ID = '135419dd18446ef2369f727e1769db19';

    private string $key;

    public function __construct()
    {
        $this->key = bin2hex(random_bytes(32));
    }

    public function keyOf(string $module): ?string
    {
        return $module === 'acme/state-log' ? $this->key : null;
    }

    public static function json(string $eventId, string $state, string $second = '00'): string
    {
        return json_encode([
            'id' => $eventId,
            'type' => 'plugin.state_changed',
            'version' => 1,
            'occurred_at' => '2026-12-18T10:00:' . $second . '.123456+00:00',
            'source' => 'shop-1',
            'payload' => ['plugin_id' => self::PLUGIN_ID, 'previous_state' => 'installed', 'state' => $state],
        ], JSON_THROW_ON_ERROR);
    }

    /**
     * The event "customer.created@1" with the reference of a customer.
     */
    public static function customerCreated(string $eventId, string $email): string
    {
        return json_encode([
            'id' => $eventId,
            'type' => 'customer.created',
            'version' => 1,
            'occurred_at' => '2026-12-21T10:00:00.123456+00:00',
            'source' => 'shop-1',
            'payload' => ['customer' => ['id' => '0123456789abcdef0123456789abcdef', 'email' => $email]],
        ], JSON_THROW_ON_ERROR);
    }

    public static function event(string $eventId, string $state, string $second = '00'): Event
    {
        return Event::fromJson(self::json($eventId, $state, $second));
    }

    /**
     * The request of the platform for an event, signed with the key of the module.
     */
    public function delivery(string $body): ServerRequestInterface
    {
        $headers = ['X-Platform-Signature' => 'sha256=' . hash_hmac('sha256', $body, $this->key)];

        $address = 'https://merchant.test:8443/platform/events/acme/state-log';

        return new ServerRequest('POST', $address, $headers, $body);
    }
}
