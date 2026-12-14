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

        if (! $subscription->isEmpty()) {
            foreach ($this->source->notificationsFor($subscription) as $notification) {
                if (($frame = $this->toNotification($notification, $subscription)) instanceof JsonRpcResponse) {
                    yield $frame;
                }
            }
        }

        yield JsonRpcResponse::result($request->id, [
            '_meta' => [MetaKey::SUBSCRIPTION_ID->value => $subscription->id],
        ]);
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
