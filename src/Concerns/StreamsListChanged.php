<?php

declare(strict_types=1);

namespace M02xime\McpListChanged\Concerns;

use Illuminate\Container\Container;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Transport\HttpTransport;
use Laravel\Mcp\Server\Transport\StdioTransport;
use M02xime\McpListChanged\ListChanged;
use M02xime\McpListChanged\Methods\Listen;
use M02xime\McpListChanged\StreamOptions;
use M02xime\McpListChanged\Subscription;
use M02xime\McpListChanged\SubscriptionSource;

/**
 * @phpstan-require-extends Server
 */
trait StreamsListChanged
{
    public function start(): void
    {
        // The stdio loop handles one message at a time, so a long-lived stream would block it.
        if (! $this->transport instanceof StdioTransport) {
            Container::getInstance()->instance(SubscriptionSource::class, new SubscriptionSource(
                $this->subscriptions(...),
                $this->listChangedOptions(),
                $this->sendListChangedHeartbeat(...),
                $this->listChangedClientGone(...),
            ));

            $this->addMethod('subscriptions/listen', Listen::class);
        }

        parent::start();
    }

    /**
     * How the subscriptions/listen stream is paced (poll interval, heartbeat, max duration).
     */
    protected function listChangedOptions(): StreamOptions
    {
        return new StreamOptions;
    }

    /**
     * The notifications to deliver on an open subscriptions/listen stream.
     *
     * By default it watches the versions written by ListChanged::touch(). Override it to use
     * your own source: yield a Response::notification() for each change, and yield null
     * whenever you wait, so the stream can write its heartbeat and notice a gone client.
     *
     * Only notifications the client requested and the server declared through its
     * capabilities (e.g. "tools.listChanged") are delivered.
     *
     * @return iterable<Response|null>
     */
    protected function subscriptions(Subscription $subscription): iterable
    {
        return ListChanged::watch($subscription, $this->listChangedVersions(...), $this->listChangedOptions()->pollInterval);
    }

    /**
     * The current version of each list the subscription honors.
     *
     * @return array<string, string|null>
     */
    protected function listChangedVersions(Subscription $subscription): array
    {
        return ListChanged::versions($subscription->lists());
    }

    /**
     * Write an SSE comment: clients ignore it, but it makes PHP notice a closed connection
     * and keeps proxies from cutting an idle stream.
     */
    protected function sendListChangedHeartbeat(): void
    {
        if (! $this->transport instanceof HttpTransport) {
            return;
        }

        echo ": ping\n\n";

        if (ob_get_level() !== 0) {
            ob_flush();
        }

        flush();
    }

    protected function listChangedClientGone(): bool
    {
        return connection_aborted() !== 0;
    }
}
