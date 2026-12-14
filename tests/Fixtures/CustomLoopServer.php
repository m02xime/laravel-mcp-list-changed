<?php

declare(strict_types=1);

namespace M02xime\McpListChanged\Tests\Fixtures;

use Laravel\Mcp\Response;
use Laravel\Mcp\Server;
use M02xime\McpListChanged\Concerns\StreamsListChanged;
use M02xime\McpListChanged\StreamOptions;
use M02xime\McpListChanged\Subscription;

/**
 * A custom hook that never ends on its own and only yields ticks.
 */
class CustomLoopServer extends Server
{
    use StreamsListChanged;

    public static bool $cleanedUp = false;

    public static int $checks = 0;

    protected array $capabilities = [
        self::CAPABILITY_TOOLS => [
            'listChanged' => true,
        ],
    ];

    protected function listChangedOptions(): StreamOptions
    {
        return new StreamOptions(heartbeatInterval: 0, maxDuration: 0);
    }

    /**
     * @return iterable<Response|null>
     */
    protected function subscriptions(Subscription $subscription): iterable
    {
        try {
            while (true) {
                yield null;
            }
        } finally {
            static::$cleanedUp = true;
        }
    }

    protected function listChangedClientGone(): bool
    {
        return ++static::$checks >= 3;
    }
}
