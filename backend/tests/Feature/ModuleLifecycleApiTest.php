<?php

namespace Tests\Feature;

use App\Models\AppModule;
use App\Models\InstalledAppModule;
use App\Models\TenantCompanyModule;
use App\Models\User;
use App\Services\Tenancy\CompanyContextResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TenantTestCase;

class ModuleLifecycleApiTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->module = AppModule::create([
            'key' => 'hrm',
            'module_key' => 'hrm',
            'display_name' => 'Human Resource Management',
            'component_name' => 'HrmMain',
            'realms' => ['company'],
            'is_system' => false,
            'is_active' => true,
            'bundle_url' => 'modules/hrm/1.0.0/bundle.js',
            'integrity' => 'sha384-PLACEHOLDER',
            'version' => '1.2.0',
            'min_kernel_version' => '1.0.0',
            'min_app_version' => '1.0.0',
            'multi_instance' => false,
            'install_scope' => 'company',
        ]);
    }

    protected function centralToken(): string
    {
        $admin = User::create([
            'name' => 'Central Admin',
            'email' => 'central-admin-'.uniqid().'@example.com',
            'password' => bcrypt('secret123'),
            'is_active' => true,
        ]);
        $token = $admin->createToken('auth_token');
        $token->token->forceFill(['tenant_id' => null])->save();

        return $token->accessToken;
    }

    public function test_install_endpoint_calls_module_install_command(): void
    {
        Artisan::partialMock()
            ->shouldReceive('call')
            ->once()
            ->with('module:install', \Mockery::on(fn (array $params) => $params['key'] === 'hrm'))
            ->andReturn(0)
            ->shouldReceive('output')
            ->andReturn('done');

        $this->withToken($this->centralToken())
            ->postJson("/api/central/app-modules/{$this->module->id}/install", [
                'tenant_ids' => [$this->tenant->id],
            ])
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_install_endpoint_with_companies_and_force_features(): void
    {
        Artisan::partialMock()
            ->shouldReceive('call')
            ->once()
            ->with('module:install', \Mockery::on(function (array $params) {
                return $params['key'] === 'hrm'
                    && $params['--tenant'] === [$this->tenant->id]
                    && $params['--companies'] === [1, 2]
                    && $params['--force-features'] === true;
            }))
            ->andReturn(0)
            ->shouldReceive('output')
            ->andReturn('');

        $this->withToken($this->centralToken())
            ->postJson("/api/central/app-modules/{$this->module->id}/install", [
                'tenant_ids' => [$this->tenant->id],
                'company_ids' => [1, 2],
                'force_features' => true,
            ])
            ->assertOk();
    }

    public function test_uninstall_endpoint_calls_module_uninstall_command(): void
    {
        Artisan::partialMock()
            ->shouldReceive('call')
            ->once()
            ->with('module:uninstall', \Mockery::on(fn (array $params) => $params['key'] === 'hrm' && $params['--hard'] === true))
            ->andReturn(0)
            ->shouldReceive('output')
            ->andReturn('');

        $this->withToken($this->centralToken())
            ->postJson("/api/central/app-modules/{$this->module->id}/uninstall", ['hard' => true])
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_install_requires_authentication(): void
    {
        $this->postJson("/api/central/app-modules/{$this->module->id}/install")
            ->assertUnauthorized();
    }

    public function test_central_per_company_toggle_writes_row(): void
    {
        $this->withToken($this->centralToken())
            ->postJson("/api/central/tenants/{$this->tenant->id}/companies/7/modules/{$this->module->id}/toggle", [
                'enabled' => true,
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('tenant_company_modules', [
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $this->module->id,
            'company_id' => 7,
            'status' => 'enabled',
        ]);
    }

    public function test_central_per_company_toggle_disables_row(): void
    {
        TenantCompanyModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $this->module->id,
            'company_id' => 7,
            'status' => 'enabled',
        ]);

        $this->withToken($this->centralToken())
            ->postJson("/api/central/tenants/{$this->tenant->id}/companies/7/modules/{$this->module->id}/toggle", [
                'enabled' => false,
            ])
            ->assertOk();

        $this->assertDatabaseHas('tenant_company_modules', [
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $this->module->id,
            'company_id' => 7,
            'status' => 'disabled',
        ]);
    }

    public function test_central_company_status_lists_modules(): void
    {
        InstalledAppModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $this->module->id,
            'status' => 'enabled',
            'version' => '1.2.0',
            'installed_at' => now(),
        ]);

        TenantCompanyModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $this->module->id,
            'company_id' => 7,
            'status' => 'disabled',
        ]);

        $response = $this->withToken($this->centralToken())
            ->getJson("/api/central/tenants/{$this->tenant->id}/companies/7/modules")
            ->assertOk();

        $hrm = collect($response->json('data'))->firstWhere('key', 'hrm');
        $this->assertTrue($hrm['is_installed']);
        $this->assertFalse($hrm['company_active']);
        $this->assertTrue($hrm['can_toggle']);
    }

    public function test_manifest_hides_not_yet_installed_optional_modules(): void
    {
        // `hrm` is an optional (non-system) module with no install row — it
        // must not appear in the tenant/company workspace manifest until the
        // tenant installs it. The module has realm 'company' so we query with
        // realm=company.
        $response = $this->actingAsManagementUser()
            ->getJson('/api/tenant/app-modules/manifest?realm=company&with_installed=1')
            ->assertOk();

        $keys = collect($response->json('modules'))->pluck('key')->all();
        $this->assertNotContains('hrm', $keys);
    }

    public function test_manifest_includes_installed_optional_module_with_installed_flag(): void
    {
        InstalledAppModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $this->module->id,
            'status' => 'enabled',
            'version' => '1.2.0',
            'installed_at' => now(),
        ]);

        $response = $this->actingAsManagementUser()
            ->getJson('/api/tenant/app-modules/manifest?realm=company&with_installed=1')
            ->assertOk();

        $hrm = collect($response->json('modules'))->firstWhere('key', 'hrm');
        $this->assertNotNull($hrm, 'Installed module should appear in the manifest');
        $this->assertSame('enabled', $hrm['installed']['status']);
        $this->assertSame('1.2.0', $hrm['installed']['version']);
    }

    public function test_manifest_resolves_relative_bundle_url_against_cdn_base(): void
    {
        InstalledAppModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $this->module->id,
            'status' => 'enabled',
            'version' => '1.2.0',
            'installed_at' => now(),
        ]);

        $response = $this->actingAsManagementUser()
            ->getJson('/api/tenant/app-modules/manifest?realm=company&with_installed=1')
            ->assertOk();

        $hrm = collect($response->json('modules'))->firstWhere('key', 'hrm');

        // Stored relative path must resolve to an absolute URL against the
        // configured CDN base (config/packages.php → PACKAGES_CDN_URL).
        $this->assertNotNull($hrm);
        $this->assertSame(
            rtrim(config('packages.cdn_url'), '/').'/modules/hrm/1.0.0/bundle.js',
            $hrm['bundle_url']
        );
    }

    public function test_manifest_hides_module_disabled_for_active_company(): void
    {
        InstalledAppModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $this->module->id,
            'status' => 'enabled',
            'version' => '1.2.0',
            'installed_at' => now(),
        ]);

        TenantCompanyModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $this->module->id,
            'company_id' => $this->company->id,
            'status' => 'disabled',
        ]);

        // The ResolveTenantBusinessContext middleware overwrites
        // config('tenant.company_id') on every request, so the company scope
        // must be carried through the request pipeline: owner bypass + header +
        // a no-op company-context resolver (the company DB is not provisioned
        // in tests, so activation must not actually run).
        $this->withinTenant(function () {
            $this->managementUser->forceFill(['can_manage_all_companies' => true])->save();
        });

        $resolver = $this->mock(CompanyContextResolver::class);
        $resolver->shouldReceive('resolve')->once();

        $response = $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) $this->company->id)
            ->getJson('/api/tenant/app-modules/manifest?realm=company&with_installed=1')
            ->assertOk();

        $keys = collect($response->json('modules'))->pluck('key')->all();
        $this->assertNotContains('hrm', $keys, 'Module disabled for the active company must be hidden');
    }

    public function test_manifest_annotates_company_active_flag(): void
    {
        InstalledAppModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $this->module->id,
            'status' => 'enabled',
            'version' => '1.2.0',
            'installed_at' => now(),
        ]);

        TenantCompanyModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $this->module->id,
            'company_id' => $this->company->id,
            'status' => 'enabled',
        ]);

        $this->withinTenant(function () {
            $this->managementUser->forceFill(['can_manage_all_companies' => true])->save();
        });

        $resolver = $this->mock(CompanyContextResolver::class);
        $resolver->shouldReceive('resolve')->once();

        $response = $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) $this->company->id)
            ->getJson('/api/tenant/app-modules/manifest?realm=company&with_installed=1')
            ->assertOk();

        $hrm = collect($response->json('modules'))->firstWhere('key', 'hrm');
        $this->assertNotNull($hrm);
        $this->assertTrue($hrm['company_active']);
        $this->assertSame('enabled', $hrm['installed']['status']);
    }
}
