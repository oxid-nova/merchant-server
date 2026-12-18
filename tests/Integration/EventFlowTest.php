<?php

declare(strict_types=1);

namespace OxidNova\MerchantServer\Tests\Integration;

use Nyholm\Psr7\ServerRequest;
use OxidNova\MerchantServer\Application;
use OxidNova\MerchantServer\Database;
use OxidNova\MerchantServer\Tests\Support\Events;
use OxidNova\MerchantServer\Tests\Support\FakePlatform;
use OxidNova\MerchantServer\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The application on a real database: the handler and the mark "processed" are one transaction.
 */
final class EventFlowTest extends TestCase
{
    private Database $database;

    private FakePlatform $platform;

    private Events $events;

    private Application $application;

    protected function setUp(): void
    {
        $this->database = TestDatabase::ofEnvironment();
        $this->database->install();
        $this->database->install();
        TestDatabase::clean($this->database->connect());
        $this->platform = new FakePlatform();
        $this->platform->plugins[Events::PLUGIN_ID] = 'acme/erp-connector';
        $this->events = new Events();
        $client = $this->platform->client();
        $this->application = new Application($client, $this->database, $this->events, new NullLogger());
    }

    protected function tearDown(): void
    {
        TestDatabase::clean($this->database->connect());
    }

    public function testEachEventIsOneLineOfTheLogInTheOrderOfTheDelivery(): void
    {
        $statuses = [];
        foreach (['event-1' => 'enabled', 'event-2' => 'disabled', 'event-1 ' => 'enabled'] as $eventId => $state) {
            $body = Events::json(trim($eventId), $state);
            $statuses[] = $this->application->handle($this->events->delivery($body))->getStatusCode();
        }

        self::assertSame([204, 204, 204], $statuses);
        self::assertSame(
            [['event-1', 'acme/erp-connector', 'enabled'], ['event-2', 'acme/erp-connector', 'disabled']],
            $this->log(),
        );
    }

    public function testEventThatWasNotProcessedIsProcessedAtTheNextDelivery(): void
    {
        $this->platform->reachable = false;
        $failed = $this->application->handle($this->events->delivery(Events::json('event-1', 'enabled')));
        $this->platform->reachable = true;
        $again = $this->application->handle($this->events->delivery(Events::json('event-1', 'enabled')));

        self::assertSame([500, 204], [$failed->getStatusCode(), $again->getStatusCode()]);
        self::assertSame([['event-1', 'acme/erp-connector', 'enabled']], $this->log());
    }

    /**
     * @return list<array{mixed, mixed, mixed}> event ID, plugin name and state of each line
     */
    private function log(): array
    {
        $response = $this->application->handle(new ServerRequest('GET', 'https://merchant.test:8443/state-changes'));
        $changes = (array) ((array) json_decode((string) $response->getBody(), true))['data'];

        return array_map(
            null,
            array_column($changes, 'event_id'),
            array_column($changes, 'plugin_name'),
            array_column($changes, 'state'),
        );
    }
}
