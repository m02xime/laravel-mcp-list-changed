<?php

declare(strict_types=1);

namespace M02xime\McpListChanged\Concerns;

use Illuminate\Container\Container;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Transport\StdioTransport;
use M02xime\McpListChanged\Methods\Listen;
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
            Container::getInstance()->instance(SubscriptionSource::class, new SubscriptionSource($this->subscriptions(...)));

            $this->addMethod('subscriptions/listen', Listen::class);
        }

        parent::start();
    }

    /**
     * The notifications to deliver on an open subscriptions/listen stream.
     *
     * Only notifications the client requested and the server declared through its
     * capabilities (e.g. "tools.listChanged") are delivered. The stream closes once
     * the iterable is exhausted.
     *
     * @return iterable<Response>
     */
    protected function subscriptions(Subscription $subscription): iterable
    {
        return [];
    }
}
