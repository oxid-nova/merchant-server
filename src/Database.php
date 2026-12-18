<?php

declare(strict_types=1);

namespace OxidNova\MerchantServer;

use OxidNova\MerchantSdk\Event\PdoProcessedEvents;
use OxidNova\MerchantSdk\InvalidConfiguration;
use OxidNova\MerchantServer\StateLog\StateChanges;
use PDO;

/**
 * The database of the merchant application. It is not the database of the platform (architecture
 * document, section 9.2). A request gets a new connection: a connection that the database closed cannot
 * stop a worker that runs for a long time.
 */
final readonly class Database
{
    private const int DEFAULT_PORT = 5432;

    public function __construct(public string $dsn, private string $user, private string $password)
    {
    }

    /**
     * @param string $url "postgresql://<user>:<password>@<host>[:<port>]/<database>"
     */
    public static function fromUrl(string $url): self
    {
        $parts = parse_url($url);
        $name = is_array($parts) ? ltrim($parts['path'] ?? '', '/') : '';
        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'postgresql' || !isset($parts['host'], $parts['user'])) {
            throw new InvalidConfiguration('MERCHANT_DATABASE_URL must be the address of a PostgreSQL database.');
        }
        if ($name === '') {
            throw new InvalidConfiguration('MERCHANT_DATABASE_URL must name the database.');
        }
        $dsn = sprintf('pgsql:host=%s;port=%d;dbname=%s', $parts['host'], $parts['port'] ?? self::DEFAULT_PORT, $name);

        return new self($dsn, rawurldecode($parts['user']), rawurldecode($parts['pass'] ?? ''));
    }

    public function connect(): PDO
    {
        return new PDO($this->dsn, $this->user, $this->password);
    }

    /**
     * Makes the tables that the database does not have. It runs at each start of the container.
     */
    public function install(): void
    {
        $connection = $this->connect();
        StateChanges::install($connection);
        (new PdoProcessedEvents($connection))->install();
    }
}
