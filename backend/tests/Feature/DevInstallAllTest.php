<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureModuleEnabled;
use App\Models\AppModule;
use App\Models\InstalledAppModule;
use App\Services\Tenancy\TenantProvisioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TenantTestCase;

/**
 * Dev install-all (config/modules.php → dev_install_all, env
 * MODULES_DEV_INSTALL_ALL=true): provisioning must seed install rows for
 * every active module — not only is_system ones — when the flag is on and
 * the app is not in production.
 */
class DevInstallAllTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function makeModule(string $key, bool $isSystem): AppModule
    {
        return AppModule::create([
            'key' => $key,
            'module_key' => $key,
            'display_name' => ucfirst($key),
            'component_name' => ucfirst($key).'Main',
            'realms' => ['company'],
            'is_system' => $isSystem,
            'is_active' => true,
            'bundle_url' => 'modules/'.$key.'/1.0.0/bundle.js',
            'version' => '1.0.0',
            'install_scope' => 'company',
            'multi_instance' => false,
            'required_features' => [],
        ]);
    }

    public function test_provisioning_installs_only_system_modules_by_default(): void
    {
        // Pin OFF explicitly — the developer .env may legitimately set
        // MODULES_DEV_INSTALL_ALL=true, which would otherwise leak into tests.
        config(['modules.dev_install_all' => false]);

        $system = $this->makeModule('core-widget', true);
        $optional = $this->makeModule('optional-widget', false);

        app(TenantProvisioningService::class)
            ->installSystemModulesForTenant($this->tenant->id);

        $this->assertTrue(InstalledAppModule::query()
            ->where('tenant_id', $this->tenant->id)
            ->where('app_module_id', $system->id)
            ->where('status', 'enabled')
            ->exists(), 'System module must be installed');

        $this->assertFalse(InstalledAppModule::query()
            ->where('tenant_id', $this->tenant->id)
            ->where('app_module_id', $optional->id)
            ->exists(), 'Optional module must NOT be installed without the dev flag');
    }

    public function test_provisioning_installs_all_active_modules_when_dev_flag_enabled(): void
    {
        config(['modules.dev_install_all' => true]);

        $system = $this->makeModule('core-widget', true);
        $optional = $this->makeModule('optional-widget', false);
        $inactive = AppModule::create([
            'key' => 'inactive-widget',
            'module_key' => 'inactive-widget',
            'display_name' => 'Inactive Widget',
            'component_name' => 'InactiveWidgetMain',
            'realms' => ['company'],
            'is_system' => false,
            'is_active' => false,
            'bundle_url' => 'modules/inactive-widget/1.0.0/bundle.js',
            'version' => '1.0.0',
            'install_scope' => 'company',
            'multi_instance' => false,
            'required_features' => [],
        ]);

        app(TenantProvisioningService::class)
            ->installSystemModulesForTenant($this->tenant->id);

        foreach ([$system, $optional] as $module) {
            $this->assertTrue(InstalledAppModule::query()
                ->where('tenant_id', $this->tenant->id)
                ->where('app_module_id', $module->id)
                ->where('status', 'enabled')
                ->exists(), "Module [{$module->key}] must be installed with the dev flag");
        }

        $this->assertFalse(InstalledAppModule::query()
            ->where('tenant_id', $this->tenant->id)
            ->where('app_module_id', $inactive->id)
            ->exists(), 'Inactive modules must never be auto-installed');
    }

    public function test_provisioning_is_idempotent_under_dev_flag(): void
    {
        config(['modules.dev_install_all' => true]);

        $service = app(TenantProvisioningService::class);
        $optional = $this->makeModule('optional-widget', false);

        $first = $service->installSystemModulesForTenant($this->tenant->id);
        $second = $service->installSystemModulesForTenant($this->tenant->id);

        $this->assertSame(1, $first, 'First pass should create one row');
        $this->assertSame(0, $second, 'Second pass must not duplicate rows');
        $this->assertSame(1, InstalledAppModule::query()
            ->where('tenant_id', $this->tenant->id)
            ->where('app_module_id', $optional->id)
            ->count());
    }

    public function test_module_middleware_bypasses_feature_gate_under_dev_flag(): void
    {
        // Mirror a paid module (e.g. payment-gateway → payments:enabled) whose
        // feature code no demo package includes.
        $module = $this->makeModule('gated-module', false);
        $module->forceFill(['required_features' => ['payments:enabled']])->save();

        InstalledAppModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $module->id,
            'status' => 'enabled',
            'version' => '1.0.0',
            'installed_at' => now(),
        ]);

        $middleware = new EnsureModuleEnabled;
        $next = fn () => response('passed');

        $this->withinTenant(function () use ($middleware, $next): void {
            // Flag off: the billing gate must still 403.
            config(['modules.dev_install_all' => false]);
            try {
                $middleware->handle(Request::create('/'), $next, 'gated-module');
                $this->fail('Expected a 403 feature-gate abort without the dev flag');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }

            // Flag on: the gate is bypassed, the request passes through.
            config(['modules.dev_install_all' => true]);
            $result = $middleware->handle(Request::create('/'), $next, 'gated-module');
            $this->assertSame('passed', $result->getContent());
        });
    }
}
