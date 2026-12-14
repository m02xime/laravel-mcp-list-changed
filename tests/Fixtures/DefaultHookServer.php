<?php

declare(strict_types=1);

namespace M02xime\McpListChanged\Tests\Fixtures;

use Laravel\Mcp\Server;
use M02xime\McpListChanged\Concerns\StreamsListChanged;
use M02xime\McpListChanged\ListChanged;
use M02xime\McpListChanged\StreamOptions;
use M02xime\McpListChanged\Subscription;

/**
 * Uses the built-in watcher, with a fast pace and a fake connection.
 */
class DefaultHookServer extends Server
{
    use StreamsListChanged;

    public static ?StreamOptions $options = null;

    /** Touch the tools list on this poll (the first read is poll 1). */
    public static ?int $touchOnPoll = null;

    /** Report the client as gone after this many checks. */
    public static ?int $goneAfterChecks = null;

    public static int $polls = 0;

    public static int $checks = 0;

    public static int $heartbeats = 0;

    /** @var array<int, array<int, string>> */
    public static array $readLists = [];

    protected array $capabilities = [
        self::CAPABILITY_TOOLS => [
            'listChanged' => true,
        ],
    ];

    public static function reset(): void
    {
        static::$options = new StreamOptions(pollInterval: 0.001, heartbeatInterval: 0, maxDuration: 0.05);
        static::$touchOnPoll = null;
        static::$goneAfterChecks = null;
        static::$polls = 0;
        static::$checks = 0;
        static::$heartbeats = 0;
        static::$readLists = [];
    }

    protected function listChangedOptions(): StreamOptions
    {
        return static::$options ?? new StreamOptions;
    }

    /**
     * @return array<string, string|null>
     */
    protected function listChangedVersions(Subscription $subscription): array
    {
        static::$polls++;
        static::$readLists[] = $subscription->lists();

        if (static::$polls === static::$touchOnPoll) {
            ListChanged::touch(ListChanged::TOOLS);
        }

        return ListChanged::versions($subscription->lists());
    }

    protected function sendListChangedHeartbeat(): void
    {
        static::$heartbeats++;
    }

    protected function listChangedClientGone(): bool
    {
        static::$checks++;

        return static::$goneAfterChecks !== null && static::$checks >= static::$goneAfterChecks;
    }
}
