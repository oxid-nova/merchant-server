<?php

declare(strict_types=1);

namespace OxidNova\MerchantServer\Tests\Unit;

use Nyholm\Psr7\ServerRequest;
use OxidNova\MerchantSdk\Module\InstalledModules;
use OxidNova\MerchantServer\Application;
use OxidNova\MerchantServer\StateLog\EventDelivery;
use OxidNova\MerchantServer\Database;
use OxidNova\MerchantServer\Tests\Support\Events;
use OxidNova\MerchantServer\Tests\Support\FakePlatform;
use OxidNova\MerchantServer\Tests\Support\RecordingLogger;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The HTTP interface of the example merchant application: the event endpoint of the SDK, the log of the
 * module as JSON, and a health address for the container.
 */
final class ApplicationTest extends TestCase
{
    private FakePlatform $platform;

    private Events $events;

    private Application $application;

    protected function setUp(): void
    {
        $database = new Database('sqlite:' . tempnam(sys_get_temp_dir(), 'merchant'), '', '');
        $database->install();
        $this->platform = new FakePlatform();
        $this->platform->plugins[Events::PLUGIN_ID] = 'acme/erp-connector';
        $this->events = new Events();
        $this->application = new Application($this->platform->client(), $database, $this->events, new NullLogger());
    }

    public function testHealthAnswersWithoutTheDatabaseAndWithoutThePlatform(): void
    {
        $this->platform->reachable = false;

        $response = $this->application->handle(new ServerRequest('GET', 'https://merchant.test:8443/health'));

        self::assertSame([200, '{"status":"healthy"}'], [$response->getStatusCode(), (string) $response->getBody()]);
    }

    public function testEventOfThePlatformIsWrittenIntoTheLogOfTheModule(): void
    {
        $delivered = $this->application->handle($this->events->delivery(Events::json('event-1', 'enabled')));
        $log = $this->application->handle(new ServerRequest('GET', 'https://merchant.test:8443/state-changes'));

        self::assertSame(204, $delivered->getStatusCode());
        self::assertSame([200, 'application/json'], [$log->getStatusCode(), $log->getHeaderLine('Content-Type')]);
        self::assertSame([[
            'event_id' => 'event-1',
            'plugin_id' => Events::PLUGIN_ID,
            'plugin_name' => 'acme/erp-connector',
            'previous_state' => 'installed',
            'state' => 'enabled',
            'occurred_at' => '2026-12-18T10:00:00.123456+00:00',
        ]], $this->changes());
    }

    public function testSameEventTwoTimesIsOneLineOfTheLog(): void
    {
        $this->application->handle($this->events->delivery(Events::json('event-1', 'enabled')));
        $second = $this->application->handle($this->events->delivery(Events::json('event-1', 'enabled')));

        self::assertSame(204, $second->getStatusCode());
        self::assertCount(1, $this->changes());
        self::assertCount(1, $this->platform->paths, 'The second delivery did not call the platform.');
    }

    /**
     * Performance budget of the SDK: one token request for each token lifetime. The application keeps
     * the client between the requests (FrankenPHP worker mode).
     */
    public function testManyEventsNeedOneTokenRequest(): void
    {
        for ($number = 1; $number <= 20; $number++) {
            $this->application->handle($this->events->delivery(Events::json('event-' . $number, 'enabled')));
        }

        self::assertCount(20, $this->changes());
        self::assertSame(1, $this->platform->tokenRequests);
    }

    public function testEventIsNotAcceptedWhenTheHandlerCannotReadThePlatform(): void
    {
        $this->platform->reachable = false;

        $response = $this->application->handle($this->events->delivery(Events::json('event-1', 'enabled')));

        self::assertSame(500, $response->getStatusCode());
        self::assertSame([], $this->changes());
    }

    public function testEventWithAWrongSignatureIsRefused(): void
    {
        $request = $this->events->delivery(Events::json('event-1', 'enabled'))
            ->withHeader('X-Platform-Signature', 'sha256=' . str_repeat('0', 64));

        self::assertSame(401, $this->application->handle($request)->getStatusCode());
        self::assertSame([], $this->changes());
    }

    /**
     * An exception that leaves the application ends the worker of the web server: the access token is
     * lost and nothing is logged. The application answers 500 and writes a log line.
     */
    public function testFailureOfTheDatabaseIsAnAnswerAndALogLine(): void
    {
        $logger = new RecordingLogger();
        $database = new Database('sqlite:/no-such-folder/merchant', '', '');
        $application = new Application($this->platform->client(), $database, $this->events, $logger);

        $log = $application->handle(new ServerRequest('GET', 'https://merchant.test:8443/state-changes'));
        $delivered = $application->handle($this->events->delivery(Events::json('event-1', 'enabled')));

        self::assertSame([500, 500], [$log->getStatusCode(), $delivered->getStatusCode()]);
        self::assertSame('', (string) $log->getBody(), 'The answer does not show the failure.');
        self::assertCount(2, $logger->lines);
        self::assertStringStartsWith('error: ', $logger->lines[0]);
    }

    /**
     * The application reads the catalog of the platform through the SDK (scope "catalog:read").
     */
    public function testProductOfThePlatformIsShownWithItsNames(): void
    {
        $this->platform->products['SHOE 42'] = [
            'sku' => 'SHOE 42',
            'active' => true,
            'name' => ['de' => 'Schuh', 'en' => 'Shoe'],
            'categories' => ['shoes'],
            'updated_at' => '2026-12-20T08:30:00+00:00',
        ];

        $request = new ServerRequest('GET', 'https://merchant.test:8443/products/SHOE%2042');
        $response = $this->application->handle($request);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['/v1/products/SHOE%2042'], $this->platform->paths);
        self::assertSame([
            'sku' => 'SHOE 42',
            'active' => true,
            'name' => ['de' => 'Schuh', 'en' => 'Shoe'],
            'categories' => ['shoes'],
            'updated_at' => '2026-12-20T08:30:00+00:00',
        ], json_decode((string) $response->getBody(), true));
    }

    public function testProductThatThePlatformDoesNotHaveIsNotFound(): void
    {
        $response = $this->application->handle(new ServerRequest('GET', 'https://merchant.test:8443/products/NONE'));

        self::assertSame(404, $response->getStatusCode());
        self::assertSame(['/v1/products/NONE'], $this->platform->paths);
    }

    public function testOtherPathIsNotFound(): void
    {
        $paths = ['/', '/state-changes/1', '/platform/events/acme/other', '/index.php', '/products/', '/products/a/b'];
        foreach ($paths as $path) {
            $response = $this->application->handle(new ServerRequest('GET', 'https://merchant.test:8443' . $path));

            self::assertSame(404, $response->getStatusCode(), $path);
        }
    }

    /**
     * A module declares its events in "extra.platform"; the platform sends only those. An event without
     * a handler in the application would be accepted and lost.
     */
    public function testEachEventThatAModuleDeclaresHasAHandler(): void
    {
        $modules = InstalledModules::fromFile(dirname(__DIR__, 2) . '/vendor/composer/installed.json');

        self::assertSame(['acme/state-log'], array_column($modules, 'name'));
        self::assertSame(['plugin.state_changed@1'], $modules[0]->manifest['events'] ?? null);
        self::assertSame(['acme/state-log', 'plugin.state_changed@1'], [EventDelivery::MODULE, EventDelivery::EVENT]);
    }

    /**
     * @return list<mixed>
     */
    private function changes(): array
    {
        $log = $this->application->handle(new ServerRequest('GET', 'https://merchant.test:8443/state-changes'));

        return array_values((array) ((array) json_decode((string) $log->getBody(), true))['data']);
    }
}
