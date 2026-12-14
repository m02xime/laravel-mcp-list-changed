<?php

declare(strict_types=1);

namespace M02xime\McpListChanged\Tests\Fixtures;

use Laravel\Mcp\Server;
use M02xime\McpListChanged\Concerns\StreamsListChanged;

class DefaultHookServer extends Server
{
    use StreamsListChanged;

    protected array $capabilities = [
        self::CAPABILITY_TOOLS => [
            'listChanged' => true,
        ],
    ];
}
