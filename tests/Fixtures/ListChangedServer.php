<?php

declare(strict_types=1);

namespace M02xime\McpListChanged\Tests\Fixtures;

use Laravel\Mcp\Response;
use Laravel\Mcp\Server;
use M02xime\McpListChanged\Concerns\StreamsListChanged;
use M02xime\McpListChanged\Subscription;

class ListChangedServer extends Server
{
    use StreamsListChanged;

    public static ?Subscription $subscription = null;

    public static bool $booted = false;

    protected array $capabilities = [
        self::CAPABILITY_TOOLS => [
            'listChanged' => true,
        ],
        self::CAPABILITY_PROMPTS => [
            'listChanged' => false,
        ],
    ];

    protected function boot(): void
    {
        static::$booted = true;
    }

    /**
     * @return iterable<Response>
     */
    protected function subscriptions(Subscription $subscription): iterable
    {
        static::$subscription = $subscription;

        yield Response::notification('notifications/tools/list_changed');
        yield Response::notification('notifications/prompts/list_changed');
        yield Response::notification('notifications/resources/updated', ['uri' => 'file://a']);
        yield Response::text('Not a notification.');
        yield Response::notification('notifications/tools/list_changed')->withMeta('reason', 'deploy');
    }
}
