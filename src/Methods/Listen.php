<?php

declare(strict_types=1);

namespace M02xime\McpListChanged\Methods;

use Generator;
use Laravel\Mcp\Enums\MetaKey;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Contracts\Method;
use Laravel\Mcp\Server\ServerContext;
use Laravel\Mcp\Transport\JsonRpcRequest;
use Laravel\Mcp\Transport\JsonRpcResponse;
use M02xime\McpListChanged\Subscription;
use M02xime\McpListChanged\SubscriptionSource;

final class Listen implements Method
{
    public function __construct(private readonly SubscriptionSource $source)
    {
        //
    }

    /**
     * @return Generator<int, JsonRpcResponse>
     */
    public function handle(JsonRpcRequest $request, ServerContext $context): Generator
    {
        $subscription = Subscription::from($request->id, $request->get('notifications'), $context);

        yield JsonRpcResponse::notification('notifications/subscriptions/acknowledged', [
            '_meta' => [MetaKey::SUBSCRIPTION_ID->value => $subscription->id],
            'notifications' => $subscription->notifications() ?: (object) [],
        ]);

        if (! $subscription->isEmpty() && ! (yield from $this->stream($subscription))) {
            // The client is gone: there is nobody left to send the result to.
            return;
        }

        yield JsonRpcResponse::result($request->id, [
            '_meta' => [MetaKey::SUBSCRIPTION_ID->value => $subscription->id],
        ]);
    }

    /**
     * Relay the hook's notifications until it ends, the max duration is reached or the client leaves.
     *
     * Every item the hook yields, a notification or a null tick, gives control back here, so the
     * stream never waits on the hook to write its heartbeat or to notice a gone client.
     *
     * @return Generator<int, JsonRpcResponse, mixed, bool> false when the client left
     */
    private function stream(Subscription $subscription): Generator
    {
        $options = $this->source->options;
        $start = microtime(true);
        $lastWrite = $start;

        foreach ($this->source->notificationsFor($subscription) as $item) {
            if (($frame = $this->toNotification($item, $subscription)) instanceof JsonRpcResponse) {
                yield $frame;

                $lastWrite = microtime(true);
            }

            if ($this->source->aborted()) {
                return false;
            }

            $now = microtime(true);

            if ($options->heartbeatInterval > 0 && $now - $lastWrite >= $options->heartbeatInterval) {
                $this->source->heartbeat();
                $lastWrite = $now;

                if ($this->source->aborted()) {
                    return false;
                }
            }

            if ($options->maxDuration > 0 && $now - $start >= $options->maxDuration) {
                break;
            }
        }

        return true;
    }

    private function toNotification(mixed $notification, Subscription $subscription): ?JsonRpcResponse
    {
        if (! $notification instanceof Response || ! $notification->isNotification()) {
            return null;
        }

        $frame = $notification->content()->toArray();

        $method = $frame['method'] ?? null;
        $params = $frame['params'] ?? [];

        if (! is_string($method) || ! $subscription->wants($method)) {
            return null;
        }

        /** @var array<string, mixed> $params */
        $params = is_array($params) ? $params : [];

        $params['_meta'] = [
            ...is_array($params['_meta'] ?? null) ? $params['_meta'] : [],
            MetaKey::SUBSCRIPTION_ID->value => $subscription->id,
        ];

        return JsonRpcResponse::notification($method, $params);
    }
}
