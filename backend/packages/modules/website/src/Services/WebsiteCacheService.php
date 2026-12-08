<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Services;

use App\Support\Modules\ModuleCache;
use Closure;
use Ibiz\Modules\Website\Enums\ContentStatus;

/**
 * Public website cache keys, namespaced by tenant + company (plan §8).
 *
 * Keys are built on top of ModuleCache (`module:website:` prefix) and add
 * `t:{tenantId}:c:{companyId}:` so a key can never be served to another
 * company. Only published values may be cached: {@see rememberPublic} and
 * {@see rememberContent} bypass the cache entirely for any non-published
 * status, so a draft can never be written to a public key.
 *
 * Content collections use a version counter rather than enumerating keys:
 * every mutation ({@see invalidateContent}) bumps `content_version`, so all
 * previous versioned keys are orphaned at once and expire via TTL. This keeps
 * invalidation O(1) for list responses whose filter signature is open-ended.
 */
class WebsiteCacheService
{
    public const MODULE_KEY = 'website';

    protected const TTL_SECONDS = 3600;

    protected const VERSION_KEY = 'content_version';

    /**
     * @param  Closure(): array<string, mixed>  $callback
     * @return array<string, mixed>
     */
    public function rememberSettings(string $tenantId, int $companyId, Closure $callback): array
    {
        return (array) ModuleCache::remember(
            self::MODULE_KEY,
            $this->key($tenantId, $companyId, 'settings'),
            self::TTL_SECONDS,
            $callback,
        );
    }

    /**
     * @param  Closure(): array<string, mixed>  $callback
     * @return array<string, mixed>
     */
    public function rememberContext(string $tenantId, int $companyId, Closure $callback): array
    {
        return (array) ModuleCache::remember(
            self::MODULE_KEY,
            $this->key($tenantId, $companyId, 'context'),
            self::TTL_SECONDS,
            $callback,
        );
    }

    /**
     * Cache any public payload only when it is published; drafts, scheduled,
     * archived, and disabled content is always executed fresh.
     *
     * @param  Closure(): mixed  $callback
     */
    public function rememberPublic(string $tenantId, int $companyId, string $key, string $status, Closure $callback): mixed
    {
        if ($status !== ContentStatus::Published->value) {
            return $callback();
        }

        return ModuleCache::remember(
            self::MODULE_KEY,
            $this->key($tenantId, $companyId, $key),
            self::TTL_SECONDS,
            $callback,
        );
    }

    /**
     * Cache a public content payload under the current content version.
     *
     * @param  Closure(): mixed  $callback
     */
    public function rememberContent(string $tenantId, int $companyId, string $key, string $status, Closure $callback): mixed
    {
        if ($status !== ContentStatus::Published->value) {
            return $callback();
        }

        $version = $this->contentVersion($tenantId, $companyId);

        return ModuleCache::remember(
            self::MODULE_KEY,
            $this->key($tenantId, $companyId, "v{$version}:{$key}"),
            self::TTL_SECONDS,
            $callback,
        );
    }

    /**
     * Current content version for a company; part of every content cache key.
     */
    public function contentVersion(string $tenantId, int $companyId): int
    {
        $value = ModuleCache::get(self::MODULE_KEY, $this->key($tenantId, $companyId, self::VERSION_KEY));

        return is_numeric($value) ? max(1, (int) $value) : 1;
    }

    /**
     * Invalidate the settings + context keys and orphan every versioned content
     * key for one company. Called after create, update, publish, unpublish,
     * restore, delete and settings changes.
     */
    public function forget(string $tenantId, int $companyId): void
    {
        ModuleCache::forget(self::MODULE_KEY, $this->key($tenantId, $companyId, 'settings'));
        ModuleCache::forget(self::MODULE_KEY, $this->key($tenantId, $companyId, 'context'));

        $this->invalidateContent($tenantId, $companyId);
    }

    /**
     * Bump the company's content version so every cached public content key is
     * superseded on the next read.
     */
    public function invalidateContent(string $tenantId, int $companyId): void
    {
        ModuleCache::put(
            self::MODULE_KEY,
            $this->key($tenantId, $companyId, self::VERSION_KEY),
            $this->contentVersion($tenantId, $companyId) + 1,
            self::TTL_SECONDS,
        );
    }

    /**
     * Invalidate a specific public key (legacy phase-W2 helper).
     */
    public function forgetKey(string $tenantId, int $companyId, string $key): void
    {
        ModuleCache::forget(self::MODULE_KEY, $this->key($tenantId, $companyId, $key));
    }

    protected function key(string $tenantId, int $companyId, string $key): string
    {
        return "t:{$tenantId}:c:{$companyId}:{$key}";
    }
}
