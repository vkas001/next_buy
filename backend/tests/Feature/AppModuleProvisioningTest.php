<?php

namespace Tests\Feature;

use App\Models\AppModule;
use App\Models\InstalledAppModule;
use App\Models\Tenant;
use App\Services\Tenancy\TenantProvisioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppModuleProvisioningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Tenant::create (stancl HasDatabase) materialises a tenant sqlite file
        // that is outside RefreshDatabase's central :memory: transaction — delete
        // it so consecutive tests can reuse the same tenant id.
        @unlink(database_path(
            config('tenancy.database.prefix').'tenant-test'.config('tenancy.database.suffix')
        ));

        AppModule::create([
            'key' => 'tenant-sales-vouchers',
            'module_key' => 'sales',
            'display_name' => 'Sales Vouchers',
            'component_name' => 'TenantSalesVouchers',
            'realms' => ['company'],
            'is_system' => true,
            'is_active' => true,
            'version' => '1.0.0',
        ]);

        AppModule::create([
            'key' => 'hrm',
            'display_name' => 'Human Resource Management',
            'component_name' => 'HrmMain',
            'realms' => ['company'],
            'is_system' => false,
            'is_active' => true,
            'version' => '1.0.0',
        ]);
    }

    public function test_install_system_modules_creates_rows_for_active_system_modules_only(): void
    {
        $tenant = Tenant::create([
            'id' => 'tenant-test',
            'name' => 'Test Tenant',
            'is_active' => true,
        ]);

        $created = app(TenantProvisioningService::class)
            ->installSystemModulesForTenant($tenant->id);

        $this->assertSame(1, $created);
        $this->assertSame(1, InstalledAppModule::where('tenant_id', $tenant->id)->count());

        $this->assertTrue(
            InstalledAppModule::where('tenant_id', $tenant->id)
                ->whereHas('module', fn ($q) => $q->where('key', 'tenant-sales-vouchers'))
                ->where('status', 'enabled')
                ->exists()
        );

        // Non-system modules are never auto-installed.
        $this->assertFalse(
            InstalledAppModule::where('tenant_id', $tenant->id)
                ->whereHas('module', fn ($q) => $q->where('key', 'hrm'))
                ->exists()
        );
    }

    public function test_install_system_modules_is_idempotent(): void
    {
        $tenant = Tenant::create([
            'id' => 'tenant-test',
            'name' => 'Test Tenant',
            'is_active' => true,
        ]);

        $service = app(TenantProvisioningService::class);
        $service->installSystemModulesForTenant($tenant->id);

        $created = $service->installSystemModulesForTenant($tenant->id);

        $this->assertSame(0, $created);
        $this->assertSame(1, InstalledAppModule::where('tenant_id', $tenant->id)->count());
    }

    public function test_install_system_modules_reenables_disabled_row(): void
    {
        $tenant = Tenant::create([
            'id' => 'tenant-test',
            'name' => 'Test Tenant',
            'is_active' => true,
        ]);

        $module = AppModule::where('key', 'tenant-sales-vouchers')->first();
        InstalledAppModule::create([
            'tenant_id' => $tenant->id,
            'app_module_id' => $module->id,
            'status' => 'disabled',
            'version' => '0.9.0',
            'installed_at' => now(),
        ]);

        app(TenantProvisioningService::class)->installSystemModulesForTenant($tenant->id);

        $row = InstalledAppModule::where('tenant_id', $tenant->id)->first();

        $this->assertSame('enabled', $row->status);
        $this->assertSame('1.0.0', $row->version);
    }

    public function test_system_module_cannot_be_uninstalled(): void
    {
        $system = AppModule::where('key', 'tenant-sales-vouchers')->first();
        $package = AppModule::where('key', 'hrm')->first();

        $this->assertFalse($system->canBeUninstalled());
        $this->assertTrue($package->canBeUninstalled());
    }

    public function test_install_system_modules_for_company_guarantees_tenant_rows(): void
    {
        $tenant = Tenant::create([
            'id' => 'tenant-test',
            'name' => 'Test Tenant',
            'is_active' => true,
        ]);

        app(TenantProvisioningService::class)
            ->installSystemModulesForCompany($tenant->id, 1);

        $this->assertSame(1, InstalledAppModule::where('tenant_id', $tenant->id)->count());
    }
}
