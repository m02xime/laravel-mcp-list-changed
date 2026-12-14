<?php

declare(strict_types=1);

use Laravel\Mcp\Facades\Mcp;
use Laravel\Mcp\Transport\JsonRpcRequest;
use M02xime\McpListChanged\ListChanged;
use M02xime\McpListChanged\StreamOptions;
use M02xime\McpListChanged\Tests\Fixtures\CustomLoopServer;
use M02xime\McpListChanged\Tests\Fixtures\DefaultHookServer;
use M02xime\McpListChanged\Tests\Fixtures\ListChangedServer;
use M02xime\McpListChanged\Tests\Fixtures\PlainServer;
use M02xime\McpListChanged\Tests\Fixtures\StdioArrayTransport;

beforeEach(function (): void {
    ListChangedServer::$subscription = null;
    ListChangedServer::$booted = false;
    DefaultHookServer::reset();
    CustomLoopServer::$cleanedUp = false;
    CustomLoopServer::$checks = 0;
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

it('closes with its result once the max duration is reached', function (): void {
    $messages = listen(DefaultHookServer::class, ['toolsListChanged' => true]);

    expect($messages)->toHaveCount(2)
        ->and($messages[0]['params']['notifications'])->toBe(['toolsListChanged' => true])
        ->and($messages[1]['id'])->toBe(7)
        ->and(DefaultHookServer::$polls)->toBeGreaterThan(1);
});

it('notifies by default when ListChanged::touch() is called during the stream', function (): void {
    DefaultHookServer::$touchOnPoll = 3;

    $messages = listen(DefaultHookServer::class, ['toolsListChanged' => true]);

    expect(array_column($messages, 'method'))->toBe([
        'notifications/subscriptions/acknowledged',
        'notifications/tools/list_changed',
    ])->and($messages[1]['params']['_meta'])->toBe(['io.modelcontextprotocol/subscriptionId' => 7])
        ->and(end($messages)['id'])->toBe(7);
});

it('only reads the versions of the honored lists', function (): void {
    listen(DefaultHookServer::class, ['toolsListChanged' => true, 'promptsListChanged' => true]);

    expect(array_unique(DefaultHookServer::$readLists, SORT_REGULAR))->toBe([['tools']]);
});

it('writes a heartbeat while the stream is idle', function (): void {
    DefaultHookServer::$options = new StreamOptions(pollInterval: 0.001, heartbeatInterval: 0.005, maxDuration: 0.05);

    listen(DefaultHookServer::class, ['toolsListChanged' => true]);

    expect(DefaultHookServer::$heartbeats)->toBeGreaterThanOrEqual(3);
});

it('writes no heartbeat when it is disabled', function (): void {
    listen(DefaultHookServer::class, ['toolsListChanged' => true]);

    expect(DefaultHookServer::$heartbeats)->toBe(0);
});

it('stops without a result as soon as the client is gone', function (): void {
    DefaultHookServer::$options = new StreamOptions(pollInterval: 0.001, heartbeatInterval: 0, maxDuration: 0);
    DefaultHookServer::$goneAfterChecks = 4;

    $messages = listen(DefaultHookServer::class, ['toolsListChanged' => true]);

    expect(array_column($messages, 'method'))->toBe(['notifications/subscriptions/acknowledged'])
        ->and(array_column($messages, 'id'))->toBe([])
        ->and(DefaultHookServer::$checks)->toBe(4);
});

it('lets a custom hook that only yields ticks be stopped and cleaned up', function (): void {
    $messages = listen(CustomLoopServer::class, ['toolsListChanged' => true]);

    expect($messages)->toHaveCount(1)
        ->and(CustomLoopServer::$checks)->toBe(3)
        ->and(CustomLoopServer::$cleanedUp)->toBeTrue();
});

it('touches lists with a single shared version', function (): void {
    ListChanged::touch(ListChanged::TOOLS, ListChanged::PROMPTS);

    $versions = ListChanged::versions(['tools', 'prompts', 'resources']);

    expect($versions['tools'])->toBeString()->toBe($versions['prompts'])
        ->and($versions['resources'])->toBeNull();

    ListChanged::touch();

    expect(ListChanged::versions(['tools', 'resources']))->each->toBeString()
        ->and(ListChanged::versions(['tools'])['tools'])->not->toBe($versions['tools']);
});

it('refuses unknown lists', function (): void {
    ListChanged::touch('agents');
})->throws(InvalidArgumentException::class, 'Unknown list [agents]');

it('validates the stream options', function (array $options): void {
    new StreamOptions(...$options);
})->throws(InvalidArgumentException::class)->with([
    'no poll interval' => [['pollInterval' => 0]],
    'negative heartbeat' => [['heartbeatInterval' => -1]],
    'negative max duration' => [['maxDuration' => -1]],
]);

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
