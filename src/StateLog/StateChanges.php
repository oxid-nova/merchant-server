<?php

declare(strict_types=1);

namespace OxidNova\MerchantServer\StateLog;

use DateTimeZone;
use OxidNova\MerchantSdk\Event\Event;
use PDO;

/**
 * The data of the module "acme/state-log": one row for each state change of a plugin. The time of a
 * change is kept as text in UTC with microseconds, so that the text order is the time order.
 */
final readonly class StateChanges
{
    /** The number of changes that the list shows. */
    public const int LIMIT = 500;

    private const string TIME_FORMAT = 'Y-m-d\TH:i:s.uP';

    public function __construct(private PDO $connection)
    {
    }

    public static function install(PDO $connection): void
    {
        $connection->exec(
            'CREATE TABLE IF NOT EXISTS state_changes ('
            . 'event_id VARCHAR(190) NOT NULL PRIMARY KEY, plugin_id VARCHAR(190) NOT NULL, '
            . 'plugin_name VARCHAR(190) NULL, previous_state VARCHAR(32) NOT NULL, state VARCHAR(32) NOT NULL, '
            . 'occurred_at VARCHAR(40) NOT NULL, recorded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP)',
        );
    }

    public function record(Event $event, string $pluginId, ?string $pluginName, string $previous, string $state): void
    {
        $this->connection
            ->prepare(
                'INSERT INTO state_changes (event_id, plugin_id, plugin_name, previous_state, state, occurred_at) '
                . 'VALUES (?, ?, ?, ?, ?, ?)',
            )
            ->execute([
                $event->id,
                $pluginId,
                $pluginName,
                $previous,
                $state,
                $event->occurredAt->setTimezone(new DateTimeZone('UTC'))->format(self::TIME_FORMAT),
            ]);
    }

    /**
     * @return list<array<string, string|null>> the newest changes (not more than LIMIT), in the order in
     *                                          which they occurred
     */
    public function all(): array
    {
        $rows = $this->connection->prepare(
            'SELECT event_id, plugin_id, plugin_name, previous_state, state, occurred_at '
            . 'FROM state_changes ORDER BY occurred_at DESC, event_id DESC LIMIT ' . self::LIMIT,
        );
        $rows->execute();
        /** @var list<array<string, string|null>> $newestFirst */
        $newestFirst = $rows->fetchAll(PDO::FETCH_ASSOC);

        return array_reverse($newestFirst);
    }
}
