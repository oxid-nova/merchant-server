<?php

declare(strict_types=1);

namespace OxidNova\MerchantServer\StateLog;

use OxidNova\MerchantSdk\Api\Plugins;
use OxidNova\MerchantSdk\Event\Event;
use OxidNova\MerchantSdk\Event\EventHandler;
use OxidNova\MerchantSdk\Event\InvalidEvent;
use OxidNova\MerchantSdk\Problem\NotFound;

/**
 * The module "acme/state-log" for the event "plugin.state_changed@1": it writes the change into its log.
 * The event has only the ID of the plugin; the module reads the name through the public API (scope
 * "plugins:read"). An exception means "not processed": the platform sends the event again.
 */
final readonly class StateChangeHandler implements EventHandler
{
    private const string UNINSTALLED = 'uninstalled';

    public function __construct(private Plugins $plugins, private StateChanges $changes)
    {
    }

    public function handle(Event $event): void
    {
        $pluginId = $event->payload['plugin_id'] ?? null;
        $previous = $event->payload['previous_state'] ?? null;
        $state = $event->payload['state'] ?? null;
        if (!is_string($pluginId) || !is_string($previous) || !is_string($state)) {
            throw InvalidEvent::field('payload of plugin.state_changed@1');
        }
        $this->changes->record($event, $pluginId, $this->nameOf($pluginId, $state), $previous, $state);
    }

    /**
     * The platform does not have an uninstalled plugin.
     */
    private function nameOf(string $pluginId, string $state): ?string
    {
        if ($state === self::UNINSTALLED) {
            return null;
        }
        try {
            return $this->plugins->get($pluginId)->name;
        } catch (NotFound) {
            return null;
        }
    }
}
