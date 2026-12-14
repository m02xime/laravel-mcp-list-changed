<?php

declare(strict_types=1);

namespace M02xime\McpListChanged;

use Closure;

/**
 * The notifications source of the server handling the current request, and how its stream is paced.
 */
final class SubscriptionSource
{
    /**
     * @param  Closure(Subscription): iterable<mixed>  $notifications
     * @param  Closure(): void  $heartbeat
     * @param  Closure(): bool  $aborted
     */
    public function __construct(
        private readonly Closure $notifications,
        public readonly StreamOptions $options = new StreamOptions,
        private readonly ?Closure $heartbeat = null,
        private readonly ?Closure $aborted = null,
    ) {
        //
    }

    /**
     * @return iterable<mixed>
     */
    public function notificationsFor(Subscription $subscription): iterable
    {
        return ($this->notifications)($subscription);
    }

    public function heartbeat(): void
    {
        if ($this->heartbeat instanceof Closure) {
            ($this->heartbeat)();
        }
    }

    public function aborted(): bool
    {
        return $this->aborted instanceof Closure && ($this->aborted)();
    }
}
