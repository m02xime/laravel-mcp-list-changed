<?php

declare(strict_types=1);

namespace M02xime\McpListChanged\Tests;

use Laravel\Mcp\Server\McpServiceProvider;
use Orchestra\Testbench\TestCase as TestbenchTestCase;

abstract class TestCase extends TestbenchTestCase
{
    protected function getPackageProviders($app): array
    {
        return [McpServiceProvider::class];
    }
}
