<?php

namespace Tests\Feature;

use App\Models\AppModule;
use App\Models\InstalledAppModule;
use App\Models\Tenant;
use App\Services\Tenancy\TenantProvisioningService;
use Database\Seeders\AppModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The masters module must exist in the app registry, sort first, stay
 * permission-free (always visible in the company workspace) and be
 * auto-installed like every other system module.
 */
class MastersAppModuleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        @unlink(database_path(
            config('tenancy.database.prefix').'tenant-test'.config('tenancy.database.suffix')
        ));

        (new AppModuleSeeder)->run();
    }

    public function test_masters_core_is_seeded_as_a_system_company_app(): void
    {
        $masters = AppModule::where('key', 'masters-core')->firstOrFail();

        $this->assertSame('masters', $masters->module_key);
        $this->assertSame('MastersCore', $masters->component_name);
        $this->assertTrue($masters->is_system);
        $this->assertTrue($masters->is_active);
        $this->assertSame(0, $masters->sort_order);
        $this->assertNull($masters->permission);
        $this->assertSame(['company'], $masters->realms);
    }

    public function test_masters_core_sorts_first_in_the_registry(): void
    {
        // The registry is launcher windows; headless module rows are excluded.
        $this->assertSame(
            'masters-core',
            AppModule::query()->windows()->ordered()->pluck('key')->first()
        );
    }

    public function test_masters_core_is_auto_installed_for_a_new_company(): void
    {
        $tenant = Tenant::create([
            'id' => 'tenant-test',
            'name' => 'Test Tenant',
            'is_active' => true,
        ]);

        app(TenantProvisioningService::class)->installSystemModulesForCompany($tenant->id, 1);

        $this->assertTrue(
            InstalledAppModule::query()
                ->where('tenant_id', $tenant->id)
                ->whereHas('module', fn ($q) => $q->where('key', 'masters-core'))
                ->where('status', 'enabled')
                ->exists()
        );
    }
}
