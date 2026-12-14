<?php

declare(strict_types=1);

use Laravel\Mcp\Facades\Mcp;
use Laravel\Mcp\Transport\JsonRpcRequest;
use M02xime\McpListChanged\Tests\Fixtures\DefaultHookServer;
use M02xime\McpListChanged\Tests\Fixtures\ListChangedServer;
use M02xime\McpListChanged\Tests\Fixtures\PlainServer;
use M02xime\McpListChanged\Tests\Fixtures\StdioArrayTransport;

beforeEach(function (): void {
    ListChangedServer::$subscription = null;
    ListChangedServer::$booted = false;
});

it('leaves servers without the trait untouched', function (): void {
    $messages = listen(PlainServer::class, ['toolsListChanged' => true]);

    expect($messages)->toHaveCount(2)
        ->and($messages[0]['method'])->toBe('notifications/subscriptions/acknowledged')
        ->and($messages[0]['params']['notifications'])->toBe([])
        ->and($messages[1]['id'])->toBe(7);
});

it('acknowledges only the notifications the server declared', function (): void {
    $messages = listen(ListChangedServer::class, [
        'toolsListChanged' => true,
        'promptsListChanged' => true,
        'resourcesListChanged' => true,
        'resourceSubscriptions' => ['file://a'],
    ]);

    expect($messages[0]['method'])->toBe('notifications/subscriptions/acknowledged')
        ->and($messages[0]['params']['_meta']['io.modelcontextprotocol/subscriptionId'])->toBe(7)
        ->and($messages[0]['params']['notifications'])->toBe(['toolsListChanged' => true]);
});

it('streams the requested list changed notifications before closing', function (): void {
    $messages = listen(ListChangedServer::class, ['toolsListChanged' => true]);

    expect($messages)->toHaveCount(4);

    expect($messages[1])->toBe([
        'jsonrpc' => '2.0',
        'method' => 'notifications/tools/list_changed',
        'params' => ['_meta' => ['io.modelcontextprotocol/subscriptionId' => 7]],
    ]);

    expect($messages[2]['method'])->toBe('notifications/tools/list_changed')
        ->and($messages[2]['params']['_meta'])->toBe([
            'reason' => 'deploy',
            'io.modelcontextprotocol/subscriptionId' => 7,
        ]);

    expect($messages[3]['id'])->toBe(7)
        ->and($messages[3]['result']['resultType'])->toBe('complete')
        ->and($messages[3]['result']['_meta']['io.modelcontextprotocol/subscriptionId'])->toBe(7);
});

it('does not run the hook when nothing was honored', function (): void {
    $messages = listen(ListChangedServer::class, ['promptsListChanged' => true]);

    expect($messages)->toHaveCount(2)
        ->and($messages[0]['params']['notifications'])->toBe([])
        ->and(ListChangedServer::$subscription)->toBeNull();
});

it('exposes the honored filter to the hook', function (): void {
    listen(ListChangedServer::class, ['toolsListChanged' => true, 'promptsListChanged' => true], id: 'listen-1');

    $subscription = ListChangedServer::$subscription;

    expect($subscription->id)->toBe('listen-1')
        ->and($subscription->notifications())->toBe(['toolsListChanged' => true])
        ->and($subscription->wants('notifications/tools/list_changed'))->toBeTrue()
        ->and($subscription->wants('notifications/prompts/list_changed'))->toBeFalse()
        ->and($subscription->wants('notifications/progress'))->toBeFalse();
});

it('closes immediately when the hook is not overridden', function (): void {
    $messages = listen(DefaultHookServer::class, ['toolsListChanged' => true]);

    expect($messages)->toHaveCount(2)
        ->and($messages[0]['params']['notifications'])->toBe(['toolsListChanged' => true])
        ->and($messages[1]['id'])->toBe(7);
});

it('keeps the default stream over stdio', function (): void {
    $messages = listen(ListChangedServer::class, ['toolsListChanged' => true], new StdioArrayTransport);

    expect($messages)->toHaveCount(2)
        ->and($messages[0]['params']['notifications'])->toBe([])
        ->and(ListChangedServer::$subscription)->toBeNull();
});

it('still boots the server', function (): void {
    listen(ListChangedServer::class, []);

    expect(ListChangedServer::$booted)->toBeTrue();
});

it('streams list changed notifications over http', function (): void {
    Mcp::web('list-changed-mcp', ListChangedServer::class);

    $message = listenMessage(['toolsListChanged' => true], 9);
    $request = new JsonRpcRequest(9, 'subscriptions/listen', $message['params']);

    $response = $this->postJson('list-changed-mcp', $message, [
        'MCP-Protocol-Version' => '2026-07-28',
        'Accept' => 'application/json, text/event-stream',
        ...$request->mirroredHeaders(),
    ]);

    $response->assertOk();

    expect(strtolower((string) $response->headers->get('Content-Type')))->toBe('text/event-stream; charset=utf-8');

    $messages = sseMessages($response->streamedContent());

    expect(array_column($messages, 'method'))->toBe([
        'notifications/subscriptions/acknowledged',
        'notifications/tools/list_changed',
        'notifications/tools/list_changed',
    ])->and(end($messages)['id'])->toBe(9);
});
