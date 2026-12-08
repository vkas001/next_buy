<?php

declare(strict_types=1);

namespace Tests\Feature\Logistics;

use App\Models\AppModule;
use App\Models\InstalledAppModule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Bootstraps the logistics module + a real sqlite company database for the
 * company-tier logistics API tests (mirrors the appointments/parties harness).
 *
 * The full company migration set uses MySQL-only DDL, so this provisions only
 * the sqlite-compatible subset the logistics tables need: foundation,
 * 01_company reference tables, masters (numbering) and the logistics module.
 */
trait InteractsWithLogisticsCompany
{
    protected AppModule $logisticsModule;

    protected function installLogisticsModule(): void
    {
        $this->logisticsModule = AppModule::create([
            'key' => 'logistics',
            'module_key' => 'logistics',
            'display_name' => 'Logistics',
            'component_name' => 'TenantLogistics',
            'realms' => ['company'],
            'is_system' => true,
            'is_active' => true,
            'bundle_url' => 'modules/logistics/1.0.0/bundle.js',
            'version' => '1.0.0',
            'min_kernel_version' => '2.0.0',
            'min_app_version' => '2.0.0',
            'install_scope' => 'company',
            'multi_instance' => false,
            'required_features' => [],
        ]);

        InstalledAppModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $this->logisticsModule->id,
            'status' => 'enabled',
            'version' => '1.0.0',
            'installed_at' => now(),
        ]);
    }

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
     * The management user's Super Admin bundle is built from
     * PermissionRegistry::all(), which does not (yet) carry the logistics
     * domain. Grant this module's permissions explicitly so route-level
     * `permission:` gating evaluates to allowed in the test harness.
     */
    protected function grantLogisticsPermissions(): void
    {
        $this->withinTenant(function (): void {
            $permissions = [
                'log_carrier:view',
                'log_carrier:create',
                'log_carrier:edit',
                'log_carrier:delete',
                'log_shipment:view',
                'log_shipment:create',
                'log_shipment:dispatch',
                'log_shipment:event',
                'log_shipment:deliver',
                'log_shipment:cancel',
            ];

            foreach ($permissions as $permission) {
                Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'api']);
            }

            $this->managementUser->givePermissionTo($permissions);

            app(PermissionRegistrar::class)->forgetCachedPermissions();
        });
    }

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
            base_path('packages/modules/masters/database/migrations/company'),
            base_path('packages/modules/logistics/database/migrations/company'),
        ];

        Artisan::call('migrate', [
            '--database' => 'company',
            '--path' => $paths,
            '--force' => true,
            '--realpath' => true,
        ]);

        DB::purge('company');
    }

    protected function authCompany(): static
    {
        return $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) $this->company->id);
    }

    protected function cleanupCompanyDatabase(): void
    {
        DB::purge('company');
        config()->offsetUnset('database.connections.company');

        foreach (glob(database_path('ibiz_test_c*')) ?: [] as $file) {
            @unlink($file);
        }
    }
}
