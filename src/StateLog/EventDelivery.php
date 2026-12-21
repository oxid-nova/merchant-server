<?php

declare(strict_types=1);

namespace OxidNova\MerchantServer\StateLog;

use Nyholm\Psr7\Factory\Psr17Factory;
use OxidNova\MerchantSdk\Event\EventEndpoint;
use OxidNova\MerchantSdk\Event\PdoProcessedEvents;
use OxidNova\MerchantSdk\Event\SigningKeys;
use OxidNova\MerchantSdk\PlatformClient;
use PDO;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;

/**
 * The event endpoint of the SDK with the handler of the module "acme/state-log".
 */
final readonly class EventDelivery
{
    /** The merchant module and the event for which it has a handler. */
    public const string MODULE = 'acme/state-log';
    public const string EVENT = 'plugin.state_changed@1';

    public function __construct(
        private PlatformClient $platform,
        private SigningKeys $keys,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param PDO $connection the database of the application: the log and the processed events
     */
    public function accept(ServerRequestInterface $request, PDO $connection): ResponseInterface
    {
        $handler = new StateChangeHandler($this->platform->plugins(), new StateChanges($connection));
        $endpoint = new EventEndpoint(
            [self::MODULE => [self::EVENT => $handler]],
            $this->keys,
            new PdoProcessedEvents($connection),
            new Psr17Factory(),
            $this->logger,
        );

        return $endpoint->handle($request);
    }
}
