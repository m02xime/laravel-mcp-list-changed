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

Use the `StreamsListChanged` trait on your server and declare the capability:

```php
<?php

namespace App\Mcp\Servers;

use Laravel\Mcp\Server;
use M02xime\McpListChanged\Concerns\StreamsListChanged;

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
}
```

Then, wherever your tools change, touch the list:

```php
use M02xime\McpListChanged\ListChanged;

ListChanged::touch(ListChanged::TOOLS);   // or PROMPTS, RESOURCES; no argument touches all three
```

That is all: there is no loop to write. Every open stream picks the change up on its next poll and sends `notifications/tools/list_changed`. A touch is one cache write, whatever the number of connected clients, and each poll reads only the lists that stream asked for, in one cache call.

The cache store must be shared by every worker (Redis, database, file on one host…). To use another store or key prefix:

```php
ListChanged::useStore('redis', prefix: 'mcp-list-changed:');
```

### Pacing the stream

Override `listChangedOptions()` to tune the stream (durations in seconds):

```php
use M02xime\McpListChanged\StreamOptions;

protected function listChangedOptions(): StreamOptions
{
    return new StreamOptions(
        pollInterval: 1.0,        // how often versions are read
        heartbeatInterval: 15.0,  // idle time before a heartbeat (0 disables it)
        maxDuration: 300.0,       // stream lifetime before it closes with its result (0 = until the client leaves)
    );
}
```

The **heartbeat** is an SSE comment (`: ping`) that clients ignore. It matters for two reasons:

- PHP only notices a closed connection when it writes to it. Without a heartbeat, a client that closes its tab keeps a worker busy until `maxDuration`; with it, the worker is freed within about two heartbeat intervals.
- Proxies and load balancers tend to cut SSE streams that stay silent too long.

When the client is gone, the stream stops right away, without sending its result.

### Your own source of changes

Override `subscriptions()` to use something other than `ListChanged::touch()` (a broadcast event, a database column…). Yield a `Response::notification()` for each change, and **yield `null` every time you wait**: that tick hands control back to the stream, so it can write its heartbeat, notice a gone client and honour `maxDuration` even while nothing changes.

```php
use Laravel\Mcp\Response;
use M02xime\McpListChanged\Subscription;

protected function subscriptions(Subscription $subscription): iterable
{
    $last = MyTools::revision();

    while (true) {
        yield null; // tick

        sleep(1);

        if (MyTools::revision() !== $last) {
            $last = MyTools::revision();

            yield Response::notification('notifications/tools/list_changed');
        }
    }
}
```

A hook that never yields while it waits still blocks its worker until it returns, as in 1.0.

### What gets sent

- The acknowledgment (`notifications/subscriptions/acknowledged`) lists only the notifications the client asked for **and** the server declared (`tools.listChanged`, `prompts.listChanged`, `resources.listChanged`), as the spec requires.
- The hook is not called at all when nothing was honoured, so the stream closes immediately.
- Every notification gets the `io.modelcontextprotocol/subscriptionId` meta, and keeps the meta you added. Anything the client did not ask for (other methods, non-notification responses, `null` ticks) is dropped.
- `Subscription` exposes `id`, `notifications()`, `lists()` and `wants($method)` if you want to skip work the client does not need:

```php
if ($subscription->wants('notifications/prompts/list_changed')) {
    // ...
}
```

## Limitations

- **Each open stream holds a worker.** The heartbeat frees it as soon as the client leaves, but an active client keeps it for up to `maxDuration`. Under PHP-FPM, size the pool for your connected clients, or use [Octane](https://laravel.com/docs/octane) (FrankenPHP, RoadRunner). Under Swoole, `connection_aborted()` is not reliable, so rely on `maxDuration`.
- **Disable response buffering** in front of PHP, or notifications only arrive when the stream closes: `fastcgi_buffering off` (or the `X-Accel-Buffering: no` header) on nginx, `responseBufferLimit="0"` on the IIS FastCGI handler.
- **A gone client can stop the script.** With `ignore_user_abort` off (PHP's default), PHP may end the request on the failed write, so `finally` blocks in your hook are not guaranteed to run. Do not rely on them to release locks.
- **HTTP only.** Over stdio the trait does nothing and the default empty acknowledgment is kept: the stdio loop handles one message at a time and a long-lived generator would block it.
- **Legacy clients** (protocol 2025-11-25 and older) never open `subscriptions/listen`, so they do not receive these notifications.
- `resourceSubscriptions` (`notifications/resources/updated`) is not supported yet.

## How it works

The trait overrides `Server::start()`. On non-stdio transports it registers its own `subscriptions/listen` handler through the public `Server::addMethod()` API and binds your `subscriptions()` hook and stream options in the container, then calls `parent::start()`. Your own `boot()` keeps working.

The handler relays what the hook yields. After each item, a notification or a `null` tick, it checks whether the client is gone, writes a heartbeat if the stream has been idle long enough, and closes the stream once `maxDuration` is reached.

## Testing

```bash
composer test
```

## License

The MIT License (MIT). See [LICENSE.md](LICENSE.md).
