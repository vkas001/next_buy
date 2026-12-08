<?php

declare(strict_types=1);

namespace App\Support\Modules;

use Illuminate\Support\Facades\Cache;

/**
 * Cross-module direct-cache layer (§8.2).
 *
 * Provides a cache namespace per module so Module A can read Module B's
 * cached data without hitting the database. Cache keys are prefixed with
 * `module:{moduleKey}:` to avoid collisions.
 *
 * Usage:
 *   ModuleCache::put('sales', 'document:42', $data, 3600);
 *   $data = ModuleCache::get('sales', 'document:42');
 *
 * The cache driver is the application's configured cache store (redis in
 * production, array/file in tests).
 */
class ModuleCache
{
    /**
     * Read a module-owned cache key.
     */
    public static function get(string $moduleKey, string $key): mixed
    {
        return Cache::get(self::prefix($moduleKey, $key));
    }

    /**
     * Write a module-owned cache key with a TTL (seconds).
     */
    public static function put(string $moduleKey, string $key, mixed $value, int $ttl = 3600): void
    {
        Cache::put(self::prefix($moduleKey, $key), $value, $ttl);
    }

    /**
     * Forget a module-owned cache key.
     */
    public static function forget(string $moduleKey, string $key): void
    {
        Cache::forget(self::prefix($moduleKey, $key));
    }

    /**
     * Remember a value through a callback, caching the result.
     */
    public static function remember(string $moduleKey, string $key, int $ttl, callable $callback): mixed
    {
        return Cache::remember(self::prefix($moduleKey, $key), $ttl, $callback);
    }

    /**
     * Build the namespaced cache key.
     */
    protected static function prefix(string $moduleKey, string $key): string
    {
        return "module:{$moduleKey}:{$key}";
    }
}
