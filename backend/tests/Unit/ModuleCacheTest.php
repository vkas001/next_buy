<?php

namespace Tests\Unit;

use App\Support\Modules\ModuleCache;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class ModuleCacheTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::store('array')->flush();
    }

    public function test_put_and_get(): void
    {
        ModuleCache::put('sales', 'doc:42', ['id' => 42], 60);
        $this->assertSame(['id' => 42], ModuleCache::get('sales', 'doc:42'));
    }

    public function test_get_returns_null_for_missing(): void
    {
        $this->assertNull(ModuleCache::get('sales', 'nonexistent'));
    }

    public function test_forget_removes_key(): void
    {
        ModuleCache::put('sales', 'doc:42', 'value', 60);
        ModuleCache::forget('sales', 'doc:42');
        $this->assertNull(ModuleCache::get('sales', 'doc:42'));
    }

    public function test_remember_caches_callback_result(): void
    {
        $callCount = 0;
        $callback = function () use (&$callCount) {
            $callCount++;

            return ['data' => 'cached'];
        };

        $result1 = ModuleCache::remember('sales', 'key1', 60, $callback);
        $result2 = ModuleCache::remember('sales', 'key1', 60, $callback);

        $this->assertSame(['data' => 'cached'], $result1);
        $this->assertSame(['data' => 'cached'], $result2);
        $this->assertSame(1, $callCount, 'Callback should be invoked only once');
    }

    public function test_caches_are_namespaced_by_module(): void
    {
        ModuleCache::put('sales', 'doc:1', 'sales-value', 60);
        ModuleCache::put('inventory', 'doc:1', 'inv-value', 60);

        $this->assertSame('sales-value', ModuleCache::get('sales', 'doc:1'));
        $this->assertSame('inv-value', ModuleCache::get('inventory', 'doc:1'));
    }
}
