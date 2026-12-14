<?php

declare(strict_types=1);

namespace M02xime\McpListChanged\Tests\Fixtures;

use Closure;
use Laravel\Mcp\Server\Contracts\Transport;

class ArrayTransport implements Transport
{
    public ?Closure $handler = null;

    /**
     * @var array<int, string>
     */
    public array $sent = [];

    public function onReceive(Closure $handler): void
    {
        $this->handler = $handler;
    }

    public function run(): void
    {
        //
    }

    public function send(string $message): void
    {
        $this->sent[] = $message;
    }

    public function stream(Closure $stream): void
    {
        $stream();
    }
}
