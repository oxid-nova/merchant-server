<?php

declare(strict_types=1);

namespace OxidNova\MerchantServer\Tests\Unit\StateLog;

use OxidNova\MerchantSdk\Event\Event;
use OxidNova\MerchantSdk\Event\InvalidEvent;
use OxidNova\MerchantServer\StateLog\CustomerCreatedHandler;
use OxidNova\MerchantServer\Tests\Support\Events;
use OxidNova\MerchantServer\Tests\Support\RecordingLogger;
use PHPUnit\Framework\TestCase;

/**
 * The merchant module "acme/state-log" for the event "customer.created@1": one line of the application
 * log for each new customer. The line has no personal data: only the domain of the e-mail address.
 */
final class CustomerCreatedHandlerTest extends TestCase
{
    public function testLineHasTheDomainAndNotTheAddress(): void
    {
        $logger = new RecordingLogger();

        (new CustomerCreatedHandler($logger))->handle(
            Event::fromJson(Events::customerCreated('event-1', 'Ada.Miller@Example.COM')),
        );

        self::assertSame(['info: A customer with an e-mail address at example.com was created.'], $logger->lines);
    }

    /**
     * An exception means "not processed": the platform sends the event again and, at the end, marks it dead.
     */
    public function testEventWithoutAnEmailAddressIsNotProcessed(): void
    {
        $logger = new RecordingLogger();
        $event = Event::fromJson(str_replace('"email"', '"mail"', Events::customerCreated('event-1', 'a@example.com')));

        try {
            (new CustomerCreatedHandler($logger))->handle($event);
            self::fail('The event was processed.');
        } catch (InvalidEvent) {
            self::assertSame([], $logger->lines);
        }
    }

    public function testTextThatIsNoEmailAddressIsNotProcessed(): void
    {
        $this->expectException(InvalidEvent::class);

        (new CustomerCreatedHandler(new RecordingLogger()))->handle(
            Event::fromJson(Events::customerCreated('event-1', 'no address')),
        );
    }
}
