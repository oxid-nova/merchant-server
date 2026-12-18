<?php

// The worker script of the merchant application. FrankenPHP starts it one time for each worker; the
// application object then serves each request, and its platform client keeps the access token.

declare(strict_types=1);

use OxidNova\MerchantServer\Server;

require dirname(__DIR__) . '/vendor/autoload.php';

$server = Server::fromEnvironment($_SERVER);
$serve = static function () use ($server): void {
    $server->serve();
};
while (frankenphp_handle_request($serve)) {
    gc_collect_cycles();
}
