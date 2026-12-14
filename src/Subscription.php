<?php

declare(strict_types=1);

namespace M02xime\McpListChanged;

use Laravel\Mcp\Server;
use Laravel\Mcp\Server\ServerContext;

final class Subscription
{
    /**
     * The list changed notifications a client may request, keyed by their subscriptions/listen filter field.
     */
    public const NOTIFICATIONS = [
        'toolsListChanged' => 'notifications/tools/list_changed',
        'promptsListChanged' => 'notifications/prompts/list_changed',
        'resourcesListChanged' => 'notifications/resources/list_changed',
    ];

    /**
     * The server capability that must be enabled to honor each filter field.
     */
    private const CAPABILITIES = [
        'toolsListChanged' => Server::CAPABILITY_TOOLS.'.listChanged',
        'promptsListChanged' => Server::CAPABILITY_PROMPTS.'.listChanged',
        'resourcesListChanged' => Server::CAPABILITY_RESOURCES.'.listChanged',
    ];

    /**
     * @param  array<string, true>  $notifications
     */
    private function __construct(
        public readonly int|string $id,
        private readonly array $notifications,
    ) {
        //
    }

    /**
     * Create a subscription that only honors the requested notifications the server declared.
     */
    public static function from(int|string $id, mixed $requested, ServerContext $context): self
    {
        $requested = is_array($requested) ? $requested : [];
        $honored = [];

        foreach (self::CAPABILITIES as $field => $capability) {
            if (($requested[$field] ?? null) === true && data_get($context->serverCapabilities, $capability) === true) {
                $honored[$field] = true;
            }
        }

        return new self($id, $honored);
    }

    /**
     * The honored notification filter, as acknowledged to the client.
     *
     * @return array<string, true>
     */
    public function notifications(): array
    {
        return $this->notifications;
    }

    /**
     * Determine if the client asked for, and the server agreed to send, the given notification.
     */
    public function wants(string $method): bool
    {
        $field = array_search($method, self::NOTIFICATIONS, true);

        return is_string($field) && array_key_exists($field, $this->notifications);
    }

    /**
     * The honored lists, as ListChanged names them (tools, prompts, resources).
     *
     * @return array<int, string>
     */
    public function lists(): array
    {
        return array_map(
            fn (string $field): string => substr($field, 0, -strlen('ListChanged')),
            array_keys($this->notifications),
        );
    }

    public function isEmpty(): bool
    {
        return $this->notifications === [];
    }
}
