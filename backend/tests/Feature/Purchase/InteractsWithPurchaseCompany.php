<?php

declare(strict_types=1);

namespace Tests\Feature\Purchase;

use App\Models\AppModule;
use App\Models\InstalledAppModule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Bootstraps the purchase module + a real sqlite company database for the
 * company-tier purchase API tests.
 *
 * The whole company migration set uses MySQL-only DDL, so — mirroring
 * InventoryCatalogApiTest — this provisions only the sqlite-compatible subset
 * needed for the purchase tables and their foreign keys: foundation, the
 * company reference tables, the accounting/inventory/masters/tax module
 * company migrations, and the core 09_purchase migrations.
 */
trait InteractsWithPurchaseCompany
{
    protected AppModule $purchaseModule;

    /**
     * Register + install the purchase module for the test tenant so the
     * module.enabled:purchase gate passes.
     */
    protected function installPurchaseModule(): void
    {
        $this->purchaseModule = AppModule::create([
            'key' => 'purchase',
            'module_key' => 'purchase',
            'display_name' => 'Purchase',
            'component_name' => 'TenantPurchaseDashboard',
            'realms' => ['company'],
            'is_system' => false,
            'is_active' => true,
            'bundle_url' => 'modules/purchase/1.0.0/bundle.js',
            'version' => '1.0.0',
            'min_kernel_version' => '2.0.0',
            'min_app_version' => '2.0.0',
            'install_scope' => 'company',
            'multi_instance' => false,
            'required_features' => [],
        ]);

        InstalledAppModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $this->purchaseModule->id,
            'status' => 'enabled',
            'version' => '1.0.0',
            'installed_at' => now(),
        ]);
    }

    /**
     * Bind the management user to the test company so the
     * ResolveTenantBusinessContext scope check permits the X-Company-ID header.
     */
    protected function assignManagementUserToCompany(): void
    {
        $this->withinTenant(function (): void {
            $this->managementUser->companyAssignments()->create([
                'company_id' => $this->company->id,
                'role_id' => $this->managerRole->id,
            ]);
        });
    }

    /**
     * Create + migrate the sqlite company database for the given company.
     */
    protected function provisionCompanyDatabase(int $companyId): void
    {
        $dbPath = database_path('ibiz_test_c'.$companyId);

        if (! is_file($dbPath)) {
            touch($dbPath);
        }

        config([
            'database.connections.company' => [
                'driver' => 'sqlite',
                'database' => $dbPath,
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);

        DB::purge('company');

        $paths = [
            database_path('migrations/tenant/00_foundation'),
            database_path('migrations/tenant/01_company'),
            base_path('packages/modules/accounting/database/migrations/company'),
            base_path('packages/modules/inventory/database/migrations/company'),
            base_path('packages/modules/masters/database/migrations/company'),
            base_path('packages/modules/tax/database/migrations/company'),
            base_path('packages/modules/purchase/database/migrations/company'),
        ];

        Artisan::call('migrate', [
            '--database' => 'company',
            '--path' => $paths,
            '--force' => true,
            '--realpath' => true,
        ]);

        DB::purge('company');
    }

    /**
     * Request builder pre-configured with the tenant header + token and the
     * active company scope.
     */
    protected function authCompany(): static
    {
        return $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) $this->company->id);
    }

    /**
     * Release the company connection and delete its sqlite file.
     */
    protected function cleanupCompanyDatabase(): void
    {
        DB::purge('company');
        config()->offsetUnset('database.connections.company');

        foreach (glob(database_path('ibiz_test_c*')) ?: [] as $file) {
            @unlink($file);
        }
    }
}
