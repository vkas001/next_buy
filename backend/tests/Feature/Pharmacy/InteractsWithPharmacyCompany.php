<?php

declare(strict_types=1);

namespace Tests\Feature\Pharmacy;

use App\Models\AppModule;
use App\Models\InstalledAppModule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

/**
 * Bootstraps the pharmacy module + a real sqlite company database for the
 * company-tier pharmacy API tests (mirrors the appointments/hrm harnesses).
 *
 * The pharmacy tables are self-contained (no cross-module FKs), so the company
 * database only needs the sqlite-compatible foundation + pharmacy migrations.
 */
trait InteractsWithPharmacyCompany
{
    protected AppModule $pharmacyModule;

    /** @var array<int, string> */
    protected array $pharmacyPermissions = [
        'pharm_drug:view',
        'pharm_drug:create',
        'pharm_drug:edit',
        'pharm_drug:delete',
        'pharm_batch:view',
        'pharm_batch:create',
        'pharm_batch:edit',
        'pharm_batch:delete',
        'pharm_dispense:view',
        'pharm_dispense:create',
        'pharm_dispense:dispense',
        'pharm_dispense:return',
        'pharm_report:expiry',
        'pharm_report:controlled',
    ];

    protected function installPharmacyModule(): void
    {
        $this->pharmacyModule = AppModule::create([
            'key' => 'pharmacy',
            'module_key' => 'pharmacy',
            'display_name' => 'Pharmacy',
            'component_name' => 'TenantPharmacy',
            'realms' => ['company'],
            'is_system' => false,
            'is_active' => true,
            'bundle_url' => 'modules/pharmacy/1.0.0/bundle.js',
            'version' => '1.0.0',
            'min_kernel_version' => '2.0.0',
            'min_app_version' => '2.0.0',
            'install_scope' => 'company',
            'multi_instance' => false,
            'required_features' => [],
            'table_prefixes' => ['pharm_'],
        ]);

        InstalledAppModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $this->pharmacyModule->id,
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
     * Give the management user the pharmacy permissions. They live in the
     * module manifest, not the core PermissionRegistry, so route-level
     * `permission:pharm_*` gating would otherwise deny the request.
     */
    protected function grantPharmacyPermissions(): void
    {
        $this->withinTenant(function (): void {
            foreach ($this->pharmacyPermissions as $permission) {
                Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'api']);
            }

            $this->managementUser->givePermissionTo($this->pharmacyPermissions);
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

        Artisan::call('migrate', [
            '--database' => 'company',
            '--path' => [
                database_path('migrations/tenant/00_foundation'),
                database_path('migrations/tenant/01_company'),
                base_path('packages/modules/pharmacy/database/migrations/company'),
            ],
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
