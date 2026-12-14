<?php

declare(strict_types=1);

namespace M02xime\McpListChanged;

use Closure;

/**
 * The notifications source of the server handling the current request.
 */
final class SubscriptionSource
{
    /**
     * @param  Closure(Subscription): iterable<mixed>  $notifications
     */
    public function __construct(private readonly Closure $notifications)
    {
        //
    }

    /**
     * @return iterable<mixed>
     */
    public function notificationsFor(Subscription $subscription): iterable
    {
        return ($this->notifications)($subscription);
    }
}
