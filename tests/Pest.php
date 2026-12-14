<?php

declare(strict_types=1);

use Laravel\Mcp\Server;
use M02xime\McpListChanged\Tests\Fixtures\ArrayTransport;
use M02xime\McpListChanged\Tests\Fixtures\StdioArrayTransport;
use M02xime\McpListChanged\Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature');

function protocolMeta(): array
{
    return [
        'io.modelcontextprotocol/protocolVersion' => '2026-07-28',
        'io.modelcontextprotocol/clientCapabilities' => [],
    ];
}

function listenMessage(array $notifications, int|string $id = 7): array
{
    return [
        'jsonrpc' => '2.0',
        'id' => $id,
        'method' => 'subscriptions/listen',
        'params' => [
            '_meta' => protocolMeta(),
            'notifications' => $notifications,
        ],
    ];
}

/**
 * Start the server on the transport, send it a subscriptions/listen request and return every message it sent back.
 *
 * @param  class-string<Server>  $server
 * @return array<int, array<string, mixed>>
 */
function listen(string $server, array $notifications, ArrayTransport|StdioArrayTransport|null $transport = null, int|string $id = 7): array
{
    $transport ??= new ArrayTransport;

    (new $server($transport))->start();

    ($transport->handler)((string) json_encode(listenMessage($notifications, $id)));

    return array_map(fn (string $sent): array => json_decode($sent, true), $transport->sent);
}

/**
 * @return array<int, array<string, mixed>>
 */
function sseMessages(string $content): array
{
    $messages = [];

    foreach (explode("\n\n", trim($content)) as $event) {
        $event = trim($event);

        // Skip SSE comments (heartbeats).
        $event = implode("\n", array_filter(explode("\n", $event), fn (string $line): bool => ! str_starts_with($line, ':')));

        if ($event !== '') {
            $messages[] = json_decode(trim(substr($event, strlen('data: '))), true);
        }
    }

    return $messages;
}
