<?php

declare(strict_types=1);

namespace OxidNova\MerchantServer\Tests\Unit\StateLog;

use OxidNova\MerchantSdk\Problem\PlatformUnreachable;
use OxidNova\MerchantServer\StateLog\StateChangeHandler;
use OxidNova\MerchantServer\StateLog\StateChanges;
use OxidNova\MerchantServer\Tests\Support\Events;
use OxidNova\MerchantServer\Tests\Support\FakePlatform;
use OxidNova\MerchantServer\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;

/**
 * The merchant module "acme/state-log": it writes each state change of a plugin into its own table, with
 * the name of the plugin that it reads through the public API (the event has only the plugin ID).
 */
final class StateChangeHandlerTest extends TestCase
{
    private FakePlatform $platform;

    private StateChanges $changes;

    private StateChangeHandler $handler;

    protected function setUp(): void
    {
        $database = TestDatabase::inMemory()->connect();
        StateChanges::install($database);
        $this->platform = new FakePlatform();
        $this->changes = new StateChanges($database);
        $this->handler = new StateChangeHandler($this->platform->client()->plugins(), $this->changes);
    }

    public function testStateChangeIsWrittenWithTheNameOfThePlugin(): void
    {
        $this->platform->plugins[Events::PLUGIN_ID] = 'acme/erp-connector';

        $this->handler->handle(Events::event('event-1', 'enabled'));

        self::assertSame(['/v1/plugins/' . Events::PLUGIN_ID], $this->platform->paths);
        self::assertSame([[
            'event_id' => 'event-1',
            'plugin_id' => Events::PLUGIN_ID,
            'plugin_name' => 'acme/erp-connector',
            'previous_state' => 'installed',
            'state' => 'enabled',
            'occurred_at' => '2026-12-18T10:00:00.123456+00:00',
        ]], $this->changes->all());
    }

    /**
     * The platform does not have an uninstalled plugin: there is nothing to read.
     */
    public function testUninstalledPluginIsWrittenWithoutACallOfThePlatform(): void
    {
        $this->handler->handle(Events::event('event-1', 'uninstalled'));

        self::assertSame([], $this->platform->paths);
        self::assertNull($this->changes->all()[0]['plugin_name']);
    }

    /**
     * The plugin was uninstalled after the event: the platform answers 404. The change is written still.
     */
    public function testPluginThatThePlatformDoesNotHaveAnyMoreIsWrittenWithoutAName(): void
    {
        $this->handler->handle(Events::event('event-1', 'disabled'));

        $change = $this->changes->all()[0];
        self::assertSame(['disabled', null], [$change['state'], $change['plugin_name']]);
    }

    /**
     * The exception tells the event endpoint "not processed": the platform sends the event again.
     */
    public function testEventIsNotProcessedWhenThePlatformDoesNotAnswer(): void
    {
        $this->platform->reachable = false;

        $this->expectException(PlatformUnreachable::class);

        try {
            $this->handler->handle(Events::event('event-1', 'enabled'));
        } finally {
            self::assertSame([], $this->changes->all());
        }
    }

    /**
     * The log grows without an end. The list has the newest changes only, so that one request cannot use
     * all the memory of a worker.
     */
    public function testListHasTheNewestChangesOnly(): void
    {
        for ($number = 1; $number <= StateChanges::LIMIT + 2; $number++) {
            $this->handler->handle(Events::event(sprintf('event-%04d', $number), 'uninstalled'));
        }

        $changes = $this->changes->all();

        self::assertCount(StateChanges::LIMIT, $changes);
        self::assertSame('event-0003', $changes[0]['event_id']);
        self::assertSame(sprintf('event-%04d', StateChanges::LIMIT + 2), $changes[StateChanges::LIMIT - 1]['event_id']);
    }

    public function testChangesAreListedInTheOrderInWhichTheyOccurred(): void
    {
        foreach (['event-b' => '01', 'event-a' => '02', 'event-c' => '03'] as $eventId => $second) {
            $this->handler->handle(Events::event($eventId, 'enabled', $second));
        }

        self::assertSame(['event-b', 'event-a', 'event-c'], array_column($this->changes->all(), 'event_id'));
    }
}
