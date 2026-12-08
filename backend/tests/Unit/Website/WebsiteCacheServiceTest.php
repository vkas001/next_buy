<?php

declare(strict_types=1);

namespace Tests\Unit\Website;

use Ibiz\Modules\Website\Services\WebsiteCacheService;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class WebsiteCacheServiceTest extends TestCase
{
    private WebsiteCacheService $cache;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::store('array')->flush();
        $this->cache = new WebsiteCacheService;
    }

    public function test_settings_are_cached_per_tenant_and_company(): void
    {
        $calls = 0;
        $callback = function () use (&$calls): array {
            $calls++;

            return ['site_name' => 'Cached'];
        };

        $this->assertSame(['site_name' => 'Cached'], $this->cache->rememberSettings('t1', 5, $callback));
        $this->assertSame(['site_name' => 'Cached'], $this->cache->rememberSettings('t1', 5, $callback));
        $this->assertSame(1, $calls);

        // A different company gets its own key.
        $this->cache->rememberSettings('t1', 6, $callback);
        $this->assertSame(2, $calls);
    }

    public function test_forget_invalidates_the_company_keys(): void
    {
        $calls = 0;
        $callback = function () use (&$calls): array {
            $calls++;

            return ['site_name' => 'Cached'];
        };

        $this->cache->rememberSettings('t1', 5, $callback);
        $this->cache->forget('t1', 5);
        $this->cache->rememberSettings('t1', 5, $callback);

        $this->assertSame(2, $calls);
    }

    public function test_drafts_are_never_cached(): void
    {
        $calls = 0;
        $callback = function () use (&$calls): array {
            $calls++;

            return ['status' => 'draft'];
        };

        $this->cache->rememberPublic('t1', 5, 'posts', 'draft', $callback);
        $this->cache->rememberPublic('t1', 5, 'posts', 'draft', $callback);
        $this->assertSame(2, $calls);

        $this->cache->rememberPublic('t1', 5, 'posts', 'published', $callback);
        $this->cache->rememberPublic('t1', 5, 'posts', 'published', $callback);
        $this->assertSame(3, $calls);
    }
}
