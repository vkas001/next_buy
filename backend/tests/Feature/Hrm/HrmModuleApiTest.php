<?php

declare(strict_types=1);

namespace Tests\Feature\Hrm;

use App\Models\InstalledAppModule;
use App\Services\Modules\ModuleManifestParser;
use Ibiz\Modules\Hrm\HrmServiceProvider;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * H1 — HRM module skeleton: installability, company migration, route group,
 * and permission/module gating.
 */
class HrmModuleApiTest extends HrmTenantTestCase
{
    use InteractsWithHrmCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installHrmModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_module_manifest_is_valid_and_provider_is_discovered(): void
    {
        $base = base_path('packages/modules/hrm');

        $manifest = app(ModuleManifestParser::class)->parse($base);

        $this->assertSame('hrm', $manifest['key']);
        $this->assertSame('HRM', $manifest['name']);
        $this->assertSame(['company'], $manifest['realms']);
        $this->assertSame('HrmMain', $manifest['component_name']);
        $this->assertSame('1.0.0', $manifest['version']);
        $this->assertFalse($manifest['is_system']);
        $this->assertSame('company', $manifest['install_scope']);
        $this->assertTrue($manifest['has_company_migrations']);
        $this->assertFalse($manifest['has_tenant_migrations']);
        $this->assertFalse($manifest['has_central_migrations']);
        $this->assertFalse($manifest['multi_instance']);
        $this->assertSame(['hrm_'], $manifest['table_prefixes']);
        $this->assertSame(['hrm:basic'], $manifest['required_features']);

        $permissions = app(ModuleManifestParser::class)->parsePermissions($base);

        $this->assertContains('hrm:employee:view', $permissions);
        $this->assertContains('hrm:attendance:self', $permissions);
        $this->assertContains('hrm:leave_request:self', $permissions);
        $this->assertContains('hrm:payslip:self', $permissions);
        $this->assertContains('hrm:payroll_run:post', $permissions);
        $this->assertContains('hrm:report:export', $permissions);

        $this->assertNotNull(app()->getProvider(HrmServiceProvider::class));
    }

    public function test_company_migration_creates_the_hrm_marker(): void
    {
        $this->assertTrue(Schema::connection('company')->hasTable('hrm_core_marker'));
    }

    public function test_meta_route_is_registered_with_prefix_and_middleware(): void
    {
        $route = Route::getRoutes()->getByName('hrm.meta');

        $this->assertNotNull($route);
        $this->assertSame('api/company/hrm/meta', $route->uri());

        $middleware = $route->gatherMiddleware();

        $this->assertContains('auth:api', $middleware);
        $this->assertContains('resolve.tenant.scope', $middleware);
        $this->assertContains('module.enabled:hrm', $middleware);
        $this->assertContains('permission:hrm:employee:view', $middleware);
    }

    public function test_meta_is_reachable_for_an_authorized_user(): void
    {
        $response = $this->authCompany()->getJson('/api/company/hrm/meta');

        $response->assertOk();
        $response->assertJsonPath('data.module', 'hrm');
        $response->assertJsonPath('data.version', '1.0.0');
        $response->assertJsonPath('data.realm', 'company');

        $this->assertContains('hrm:employee:view', $response->json('data.permissions'));
        $this->assertContains('hrm:attendance:self', $response->json('data.permissions'));
    }

    public function test_meta_requires_the_employee_view_permission(): void
    {
        [$token] = $this->createUserWithRole($this->accountantRole, 'hrm-viewer');

        $this->withCompanyToken($token)
            ->getJson('/api/company/hrm/meta')
            ->assertForbidden();
    }

    public function test_meta_is_blocked_when_the_module_is_not_installed_for_the_tenant(): void
    {
        InstalledAppModule::query()
            ->where('app_module_id', $this->hrmModule->id)
            ->delete();

        $this->authCompany()
            ->getJson('/api/company/hrm/meta')
            ->assertForbidden();
    }
}
