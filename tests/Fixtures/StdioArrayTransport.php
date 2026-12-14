<?php

declare(strict_types=1);

namespace M02xime\McpListChanged\Tests\Fixtures;

use Closure;
use Laravel\Mcp\Server\Transport\StdioTransport;

class StdioArrayTransport extends StdioTransport
{
    /**
     * @var (Closure(string): void)|null
     */
    public ?Closure $handler = null;

    /**
     * @var array<int, string>
     */
    public array $sent = [];

    public function send(string $message): void
    {
        $this->sent[] = $message;
    }
}
