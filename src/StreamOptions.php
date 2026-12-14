<?php

declare(strict_types=1);

namespace M02xime\McpListChanged;

use InvalidArgumentException;

/**
 * How a subscriptions/listen stream is paced. All durations are in seconds.
 */
final class StreamOptions
{
    /**
     * @param  float  $pollInterval  How often the built-in watcher reads the list versions.
     * @param  float  $heartbeatInterval  Idle time before an SSE comment is written, so a gone client is noticed (0 disables it).
     * @param  float  $maxDuration  How long a stream stays open before it is closed with its result (0 keeps it open until the client leaves).
     */
    public function __construct(
        public readonly float $pollInterval = 1.0,
        public readonly float $heartbeatInterval = 15.0,
        public readonly float $maxDuration = 300.0,
    ) {
        if ($pollInterval <= 0) {
            throw new InvalidArgumentException('The poll interval must be greater than zero.');
        }

        if ($heartbeatInterval < 0 || $maxDuration < 0) {
            throw new InvalidArgumentException('The heartbeat interval and the max duration may not be negative.');
        }
    }
}
