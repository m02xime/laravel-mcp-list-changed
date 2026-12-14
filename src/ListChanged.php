<?php

declare(strict_types=1);

namespace M02xime\McpListChanged;

use Closure;
use Generator;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use Laravel\Mcp\Response;

final class ListChanged
{
    public const TOOLS = 'tools';

    public const PROMPTS = 'prompts';

    public const RESOURCES = 'resources';

    private const LISTS = [self::TOOLS, self::PROMPTS, self::RESOURCES];

    private static ?string $store = null;

    private static string $prefix = 'mcp-list-changed:';

    /**
     * Use another cache store than the default one (it must be shared by every worker).
     */
    public static function useStore(?string $store, string $prefix = 'mcp-list-changed:'): void
    {
        self::$store = $store;
        self::$prefix = $prefix;
    }

    /**
     * Tell every open stream that these lists changed: one cache write, no matter how many clients listen.
     */
    public static function touch(string ...$lists): void
    {
        $lists = $lists === [] ? self::LISTS : $lists;
        $version = bin2hex(random_bytes(8));
        $values = [];

        foreach ($lists as $list) {
            if (! in_array($list, self::LISTS, true)) {
                throw new InvalidArgumentException("Unknown list [{$list}]. Use tools, prompts or resources.");
            }

            $values[self::$prefix.$list] = $version;
        }

        self::cache()->setMultiple($values);
    }

    /**
     * The current version of each given list, read in a single cache call.
     *
     * @param  array<int, string>  $lists
     * @return array<string, string|null>
     */
    public static function versions(array $lists): array
    {
        if ($lists === []) {
            return [];
        }

        $values = [];

        foreach (self::cache()->getMultiple(array_map(fn (string $list): string => self::$prefix.$list, $lists)) as $key => $value) {
            $values[$key] = $value;
        }

        $versions = [];

        foreach ($lists as $list) {
            $value = $values[self::$prefix.$list] ?? null;
            $versions[$list] = is_scalar($value) ? (string) $value : null;
        }

        return $versions;
    }

    /**
     * Poll the versions and yield a list_changed notification for every list whose version moved.
     *
     * Between two polls it yields null, a tick that lets the stream write its heartbeat,
     * notice a gone client and honor its max duration without waiting for a change.
     *
     * @param  Closure(Subscription): array<string, string|null>  $versions
     * @return Generator<int, Response|null>
     */
    public static function watch(Subscription $subscription, Closure $versions, float $pollInterval): Generator
    {
        $known = $versions($subscription);

        while (true) {
            yield null;

            usleep((int) ($pollInterval * 1_000_000));

            $current = $versions($subscription);

            foreach ($current as $list => $version) {
                if (($known[$list] ?? null) !== $version) {
                    yield Response::notification("notifications/{$list}/list_changed");
                }
            }

            $known = $current;
        }
    }

    private static function cache(): Repository
    {
        return Cache::store(self::$store);
    }
}
