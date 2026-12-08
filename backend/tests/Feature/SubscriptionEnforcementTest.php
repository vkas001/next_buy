<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\CheckTenantPackage;
use App\Models\Package;
use App\Models\PackageFeature;
use App\Models\Tenant;
use App\Services\Subscription\LimitEnforcer;
use Database\Seeders\PackageSeeder;
use Illuminate\Http\Request;
use Tests\TenantTestCase;

/**
 * Subscription runtime: tenant state derivation, the package gate
 * (read-only vs suspended vs grace), limit enforcement and the feature-code
 * registry (subscription-design §2–§3).
 */
class SubscriptionEnforcementTest extends TenantTestCase
{
    private function makeTenant(array $attributes = []): Tenant
    {
        return Tenant::create(array_merge([
            'id' => 'sub-'.uniqid(),
            'name' => 'Sub Tenant',
            'is_active' => true,
        ], $attributes));
    }

    private function passThrough(): \Closure
    {
        return fn () => response('ok');
    }

    // ── Tenant state derivation ───────────────────────────────────────────

    public function test_expired_beyond_grace_is_read_only(): void
    {
        $tenant = $this->makeTenant([
            'package_expires_at' => now()->subDays(10),
        ]);

        $this->assertTrue($tenant->isExpired());
        $this->assertFalse($tenant->inGrace());
        $this->assertTrue($tenant->isReadOnly());
        $this->assertFalse($tenant->isPackageActive());
    }

    public function test_within_grace_is_read_write_not_expired(): void
    {
        config(['packages.grace_period_days' => 3]);

        $tenant = $this->makeTenant([
            'package_expires_at' => now()->subDay(),
        ]);

        $this->assertTrue($tenant->inGrace());
        $this->assertFalse($tenant->isExpired());
        $this->assertTrue($tenant->isPackageActive());
        $this->assertFalse($tenant->isReadOnly());
    }

    public function test_suspended_is_distinct_from_expired(): void
    {
        $tenant = $this->makeTenant([
            'is_active' => false,
            'package_expires_at' => now()->addYear(),
        ]);

        $this->assertTrue($tenant->isSuspended());
        $this->assertFalse($tenant->isExpired());
        $this->assertFalse($tenant->isPackageActive());
    }

    public function test_lifetime_package_never_expires(): void
    {
        $tenant = $this->makeTenant(['package_expires_at' => null]);

        $this->assertFalse($tenant->isExpired());
        $this->assertTrue($tenant->isPackageActive());
    }

    // ── Gate middleware matrix ────────────────────────────────────────────

    public function test_expired_tenant_reads_pass_but_writes_are_blocked(): void
    {
        $tenant = $this->makeTenant(['package_expires_at' => now()->subDays(10)]);
        tenancy()->initialize($tenant);

        $middleware = app(CheckTenantPackage::class);

        $read = $middleware->handle(Request::create('/api/tenant/companies', 'GET'), $this->passThrough());
        $this->assertSame(200, $read->getStatusCode());
        $this->assertSame('read_only', $read->headers->get('X-Subscription-Status'));

        $write = $middleware->handle(Request::create('/api/tenant/companies', 'POST'), $this->passThrough());
        $this->assertSame(403, $write->getStatusCode());
        $this->assertStringContainsString('read_only', $write->getContent());

        tenancy()->end();
    }

    public function test_grace_tenant_writes_pass_with_grace_header(): void
    {
        $tenant = $this->makeTenant(['package_expires_at' => now()->subDay()]);
        tenancy()->initialize($tenant);

        $response = app(CheckTenantPackage::class)
            ->handle(Request::create('/api/tenant/companies', 'POST'), $this->passThrough());

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('grace', $response->headers->get('X-Subscription-Status'));

        tenancy()->end();
    }

    public function test_suspended_tenant_is_fully_blocked_except_exempt(): void
    {
        $tenant = $this->makeTenant([
            'is_active' => false,
            'package_expires_at' => now()->addYear(),
        ]);
        tenancy()->initialize($tenant);

        $middleware = app(CheckTenantPackage::class);

        $blocked = $middleware->handle(Request::create('/api/tenant/companies', 'GET'), $this->passThrough());
        $this->assertSame(403, $blocked->getStatusCode());
        $this->assertStringContainsString('suspended', $blocked->getContent());

        $exempt = $middleware->handle(Request::create('/api/tenant/auth/me', 'GET'), $this->passThrough());
        $this->assertSame(200, $exempt->getStatusCode());

        tenancy()->end();
    }

    // ── Limit enforcement ─────────────────────────────────────────────────

    public function test_limit_enforcer_reads_tenant_then_package(): void
    {
        $package = Package::create([
            'name' => 'lim-'.uniqid(),
            'display_name' => 'Limits',
            'price' => 0,
            'billing_cycle' => 'monthly',
            'max_users' => 3,
            'max_clients' => 3,
        ]);

        $tenant = $this->makeTenant(['package_id' => $package->id, 'max_users' => 5]);
        $enforcer = app(LimitEnforcer::class);

        $this->assertSame(5, $enforcer->value($tenant, 'max_users'));
        $this->assertSame(3, $enforcer->value($tenant, 'max_clients'));

        $this->assertFalse($enforcer->reached($tenant, 'max_users', 4));
        $this->assertTrue($enforcer->reached($tenant, 'max_users', 5));
        $this->assertNull($enforcer->denial($tenant, 'max_users', 4));
        $this->assertSame(403, $enforcer->denial($tenant, 'max_users', 5)?->getStatusCode());
    }

    public function test_negative_limit_is_unlimited(): void
    {
        $tenant = $this->makeTenant(['max_users' => -1]);
        $enforcer = app(LimitEnforcer::class);

        $this->assertFalse($enforcer->reached($tenant, 'max_users', 9999));
        $this->assertNull($enforcer->denial($tenant, 'max_users', 9999));
    }

    // ── Feature-code registry covers module requirements ──────────────────

    public function test_feature_registry_covers_module_required_features(): void
    {
        $this->seed(PackageSeeder::class);

        // Codes declared by installed module manifests' `required_features`.
        foreach (['hrm:basic', 'integration:devices', 'integration:zkteco', 'payments:enabled'] as $code) {
            $this->assertTrue(
                PackageFeature::query()->where('code', $code)->exists(),
                "Package feature registry is missing required code: {$code}",
            );
        }
    }
}
