<?php

declare(strict_types=1);

namespace OxidNova\MerchantServer;

use Nyholm\Psr7\Factory\Psr17Factory;
use OxidNova\MerchantSdk\Event\EventEndpoint;
use OxidNova\MerchantSdk\Event\PdoProcessedEvents;
use OxidNova\MerchantSdk\Event\SigningKeys;
use OxidNova\MerchantSdk\PlatformClient;
use OxidNova\MerchantServer\StateLog\StateChangeHandler;
use OxidNova\MerchantServer\StateLog\StateChanges;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The example merchant application. It is a separate process with its own database, and it knows the
 * platform only through the merchant SDK.
 *
 *   POST /platform/events/<module>   the events of the platform (event endpoint of the SDK)
 *   GET  /state-changes              the newest lines of the log of the module "acme/state-log" as JSON
 *   GET  /health                     for the health check of the container
 *
 * One object serves all requests of a worker: the platform client keeps its access token between them.
 */
final readonly class Application implements RequestHandlerInterface
{
    /** The merchant module of this application and the event for which it has a handler. */
    public const string MODULE = 'acme/state-log';
    public const string EVENT = 'plugin.state_changed@1';

    public function __construct(
        private PlatformClient $platform,
        private Database $database,
        private SigningKeys $keys,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * No exception leaves this method: an exception would end the worker of the web server, and with it
     * the access token of the platform client. A failure is a log line and the status 500, which makes
     * the platform send an event again.
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        try {
            return $this->route($request);
        } catch (Throwable $failure) {
            $this->logger->error('Request {method} {path} failed.', [
                'method' => $request->getMethod(),
                'path' => $request->getUri()->getPath(),
                'exception' => $failure,
            ]);

            return (new Psr17Factory())->createResponse(500);
        }
    }

    private function route(ServerRequestInterface $request): ResponseInterface
    {
        $path = $request->getUri()->getPath();
        if (str_starts_with($path, EventEndpoint::pathOf(''))) {
            return $this->events($request);
        }
        if ($request->getMethod() === 'GET' && $path === '/health') {
            return $this->json(['status' => 'healthy']);
        }
        if ($request->getMethod() === 'GET' && $path === '/state-changes') {
            return $this->json(['data' => (new StateChanges($this->database->connect()))->all()]);
        }

        return (new Psr17Factory())->createResponse(404);
    }

    private function events(ServerRequestInterface $request): ResponseInterface
    {
        $connection = $this->database->connect();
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

    /**
     * @param array<string, mixed> $body
     */
    private function json(array $body): ResponseInterface
    {
        $factory = new Psr17Factory();

        return $factory->createResponse(200)
            ->withHeader('Content-Type', 'application/json')
            ->withBody($factory->createStream(json_encode($body, JSON_THROW_ON_ERROR)));
    }
}
