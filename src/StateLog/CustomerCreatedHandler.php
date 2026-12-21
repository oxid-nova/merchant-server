<?php

declare(strict_types=1);

namespace OxidNova\MerchantServer\StateLog;

use OxidNova\MerchantSdk\Event\Event;
use OxidNova\MerchantSdk\Event\EventHandler;
use OxidNova\MerchantSdk\Event\InvalidEvent;
use Psr\Log\LoggerInterface;

/**
 * The module "acme/state-log" for the event "customer.created@1": one line of the application log for each
 * new customer. The line has no personal data: only the domain of the e-mail address.
 */
final readonly class CustomerCreatedHandler implements EventHandler
{
    public function __construct(private LoggerInterface $logger)
    {
    }

    public function handle(Event $event): void
    {
        $customer = $event->payload['customer'] ?? null;
        $domain = EmailDomain::from(is_array($customer) ? ($customer['email'] ?? null) : null);
        if ($domain === null) {
            throw InvalidEvent::field('payload of customer.created@1');
        }
        $this->logger->info('A customer with an e-mail address at ' . $domain . ' was created.');
    }
}
