<?php

declare(strict_types=1);

namespace OxidNova\MerchantServer;

use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7Server\ServerRequestCreator;
use OxidNova\MerchantSdk\Configuration;
use OxidNova\MerchantSdk\Event\SigningKeyFiles;
use OxidNova\MerchantSdk\PlatformClient;

/**
 * Connects the application to the PHP process: it builds the application from the environment, reads a
 * request from the PHP globals and sends the answer.
 */
final readonly class Server
{
    private function __construct(private Application $application)
    {
    }

    /**
     * Each variable is required. A missing one stops the worker with the name of the variable.
     *
     * @param array<array-key, mixed> $environment
     */
    public static function fromEnvironment(array $environment): self
    {
        return new self(new Application(
            PlatformClient::connect(Configuration::fromEnvironment($environment)),
            Database::fromUrl(Configuration::value($environment, 'MERCHANT_DATABASE_URL')),
            new SigningKeyFiles(Configuration::value($environment, 'MERCHANT_SIGNING_KEYS')),
            new StderrLogger(),
        ));
    }

    public function serve(): void
    {
        $factory = new Psr17Factory();
        $request = (new ServerRequestCreator($factory, $factory, $factory, $factory))->fromGlobals();
        $response = $this->application->handle($request);
        http_response_code($response->getStatusCode());
        foreach ($response->getHeaders() as $name => $values) {
            header($name . ': ' . implode(', ', $values));
        }
        echo $response->getBody();
    }
}
