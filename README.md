# Laravel MCP List Changed

[![Tests](https://github.com/m02xime/laravel-mcp-list-changed/actions/workflows/tests.yml/badge.svg)](https://github.com/m02xime/laravel-mcp-list-changed/actions/workflows/tests.yml)
[![License](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE.md)

Let your [Laravel MCP](https://github.com/laravel/mcp) servers tell connected clients when their tools, prompts or resources have changed.

Out of the box, `laravel/mcp` acknowledges every `subscriptions/listen` request with an empty filter and closes the stream right away, and every server advertises `listChanged: false`. A client that already loaded your tool list keeps using it until its cache expires or it reconnects.

This package adds an opt-in hook that streams the [MCP 2026-07-28](https://modelcontextprotocol.io/specification/2026-07-28/server/tools#list-changed-notification) `list_changed` notifications on the `subscriptions/listen` stream, without patching `laravel/mcp`.

> **Background.** This started as [laravel/mcp#436](https://github.com/laravel/mcp/pull/436), for [issue #355](https://github.com/laravel/mcp/issues/355). The maintainers chose to keep the core small and suggested releasing it as an additional package so the community can still use it. This is that package.

## Requirements

- PHP 8.3+
- Laravel 12 or 13
- `laravel/mcp` ^1.4
- An HTTP server (`Mcp::web`). Over stdio the default behaviour is kept, see [Limitations](#limitations).

## Installation

```bash
composer require m02xime/laravel-mcp-list-changed
```

No service provider or configuration is needed.

## Usage

Use the `StreamsListChanged` trait on your server, declare the capability, and yield notifications from the `subscriptions()` hook:

```php
<?php

namespace App\Mcp\Servers;

use Illuminate\Support\Facades\Cache;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server;
use M02xime\McpListChanged\Concerns\StreamsListChanged;
use M02xime\McpListChanged\Subscription;

class AppServer extends Server
{
    use StreamsListChanged;

    protected array $capabilities = [
        self::CAPABILITY_TOOLS => ['listChanged' => true],
        self::CAPABILITY_RESOURCES => ['listChanged' => false],
        self::CAPABILITY_PROMPTS => ['listChanged' => false],
    ];

    protected array $tools = [
        // ...
    ];

    protected function subscriptions(Subscription $subscription): iterable
    {
        $version = Cache::get('mcp.tools.version');
        $deadline = now()->addMinutes(5);

        while (now()->lt($deadline)) {
            if (Cache::get('mcp.tools.version') !== $version) {
                $version = Cache::get('mcp.tools.version');

                yield Response::notification('notifications/tools/list_changed');
            }

            sleep(1);
        }
    }
}
```

Then bump the version wherever your tools change:

```php
Cache::forever('mcp.tools.version', now()->timestamp);
```

How you detect a change (a cache key, polling, a broadcast event…) and how long you keep the stream open is up to your application. When the iterable ends, the server sends the `subscriptions/listen` result and closes the stream; clients may open a new one.

### What gets sent

- The acknowledgment (`notifications/subscriptions/acknowledged`) lists only the notifications the client asked for **and** the server declared (`tools.listChanged`, `prompts.listChanged`, `resources.listChanged`), as the spec requires.
- The hook is not called at all when nothing was honoured, so the stream closes immediately as before.
- Every notification you yield gets the `io.modelcontextprotocol/subscriptionId` meta. Anything the client did not ask for (other methods, non-notification responses) is dropped.
- `Subscription` exposes `id`, `notifications()` and `wants($method)` if you want to skip work the client does not need:

```php
if ($subscription->wants('notifications/prompts/list_changed')) {
    // ...
}
```

## Limitations

- **Long-running runtimes only.** Each open `subscriptions/listen` stream holds a PHP worker for as long as your hook runs. Under PHP-FPM a handful of clients can exhaust the pool, which is why `laravel/mcp` does not do this by default. Use it with [Octane](https://laravel.com/docs/octane) (FrankenPHP, Swoole, RoadRunner) and keep the stream bounded.
- **HTTP only.** Over stdio the trait does nothing and the default empty acknowledgment is kept: the stdio loop handles one message at a time and a long-lived generator would block it.
- **Legacy clients** (protocol 2025-11-25 and older) never open `subscriptions/listen`, so they do not receive these notifications.
- `resourceSubscriptions` (`notifications/resources/updated`) is not supported yet.

## How it works

The trait overrides `Server::start()`. On non-stdio transports it registers its own `subscriptions/listen` handler through the public `Server::addMethod()` API and binds your `subscriptions()` hook in the container, then calls `parent::start()`. Your own `boot()` keeps working.

## Testing

```bash
composer test
```

## License

The MIT License (MIT). See [LICENSE.md](LICENSE.md).
