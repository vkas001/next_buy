<?php

namespace Tests\Feature;

use App\Http\Middleware\ResetPermissionCache;
use Illuminate\Http\Request;
use Mockery;
use Spatie\Permission\PermissionRegistrar;
use Tests\TenantTestCase;

class PermissionCacheResetTest extends TenantTestCase
{
    public function test_middleware_forgets_the_cached_permissions(): void
    {
        $registrar = Mockery::mock(PermissionRegistrar::class);
        $registrar->shouldReceive('forgetCachedPermissions')->once();
        $this->app->instance(PermissionRegistrar::class, $registrar);

        $response = (new ResetPermissionCache)->handle(
            Request::create('/api/tenant/companies', 'GET'),
            fn () => response('ok'),
        );

        $this->assertSame(200, $response->getStatusCode());
    }

    public function test_permission_gated_tenant_route_resolves_without_a_manual_cache_reset(): void
    {
        // Deliberately NOT calling actingAsManagementUser(), which manually
        // forgets the cache: the middleware must do it so the permission check
        // rebuilds from the tenant database.
        $this->withHeader('X-Tenant-ID', $this->tenant->id)
            ->withToken($this->authToken)
            ->getJson('/api/tenant/companies')
            ->assertOk();
    }
}
