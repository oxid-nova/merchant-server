<?php

declare(strict_types=1);

namespace OxidNova\MerchantServer\Tests\Support;

use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use OxidNova\MerchantSdk\Auth\AccessTokens;
use OxidNova\MerchantSdk\Http\Transport;
use OxidNova\MerchantSdk\PlatformClient;
use OxidNova\MerchantSdk\SystemClock;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

/**
 * A platform for the tests: a PSR-18 client that knows plugins by their ID and counts the requests.
 */
final class FakePlatform implements ClientInterface
{
    /** @var list<string> the paths of the API requests, without the token requests */
    public array $paths = [];

    public int $tokenRequests = 0;

    public bool $reachable = true;

    /** @var array<string, string> plugin ID => plugin name */
    public array $plugins = [];

    /** @var array<string, array<string, mixed>> SKU => product of the catalog */
    public array $products = [];

    /** @var array<string, array<string, mixed>> ID => customer */
    public array $customers = [];

    public function client(): PlatformClient
    {
        $factory = new Psr17Factory();
        $url = 'https://platform.test:8443';
        $tokens = new AccessTokens($this, $factory, $factory, new SystemClock(), $url, 'state-log');

        return new PlatformClient(new Transport($this, $factory, $factory, $tokens, $url));
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        if (!$this->reachable) {
            throw new class ('No answer.') extends RuntimeException implements NetworkExceptionInterface
            {
                public function getRequest(): RequestInterface
                {
                    throw new RuntimeException('Not used by the tests.');
                }
            };
        }
        $path = $request->getUri()->getPath();
        if ($path === '/v1/oauth/token') {
            $this->tokenRequests++;

            $token = ['access_token' => 'made-by-the-test', 'token_type' => 'Bearer', 'expires_in' => 3600];

            return self::json(200, $token);
        }
        $this->paths[] = $path;
        if (str_starts_with($path, '/v1/products/')) {
            $product = $this->products[rawurldecode(substr($path, 13))] ?? null;

            return $product === null ? self::notFound() : self::json(200, $product);
        }
        if (str_starts_with($path, '/v1/customers/')) {
            $customer = $this->customers[rawurldecode(substr($path, 14))] ?? null;

            return $customer === null ? self::notFound() : self::json(200, $customer);
        }
        $pluginId = basename($path);
        if (!isset($this->plugins[$pluginId])) {
            return self::notFound();
        }

        return self::json(200, [
            'id' => $pluginId,
            'name' => $this->plugins[$pluginId],
            'version' => '1.0.0',
            'state' => 'enabled',
        ]);
    }

    private static function notFound(): ResponseInterface
    {
        return self::json(404, ['type' => 'about:blank', 'title' => 'Not Found', 'status' => 404]);
    }

    /**
     * @param array<string, mixed> $body
     */
    private static function json(int $status, array $body): ResponseInterface
    {
        return new Response($status, ['Content-Type' => 'application/json'], json_encode($body, JSON_THROW_ON_ERROR));
    }
}
