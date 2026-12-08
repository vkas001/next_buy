<?php

declare(strict_types=1);

namespace Tests\Feature\Bar;

use App\Models\AppModule;
use App\Models\InstalledAppModule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

/**
 * Bootstraps the bar module + a real sqlite company database for the
 * company-tier bar API tests (mirrors the hrm/appointments harnesses).
 *
 * Bar is a newer module whose permissions are not (yet) part of the shared
 * PermissionRegistry, so this trait seeds and grants them directly.
 */
trait InteractsWithBarCompany
{
    protected AppModule $barModule;

    /**
     * @return array<int, string>
     */
    protected function barPermissions(): array
    {
        return [
            'bar_table:view', 'bar_table:create', 'bar_table:edit', 'bar_table:delete',
            'bar_tab:view', 'bar_tab:create', 'bar_tab:edit', 'bar_tab:delete', 'bar_tab:close',
            'bar_order:view', 'bar_order:create', 'bar_order:edit', 'bar_order:delete', 'bar_order:complete',
            'bar_order_line:view', 'bar_order_line:create', 'bar_order_line:delete',
        ];
    }

    protected function installBarModule(): void
    {
        $this->barModule = AppModule::create([
            'key' => 'bar',
            'module_key' => 'bar',
            'display_name' => 'Bar',
            'component_name' => 'TenantBar',
            'realms' => ['company'],
            'is_system' => false,
            'is_active' => true,
            'bundle_url' => 'modules/bar/1.0.0/bundle.js',
            'version' => '1.0.0',
            'min_kernel_version' => '2.0.0',
            'min_app_version' => '2.0.0',
            'install_scope' => 'company',
            'multi_instance' => false,
            'required_features' => [],
            'table_prefixes' => ['bar_'],
        ]);

        InstalledAppModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $this->barModule->id,
            'status' => 'enabled',
            'version' => '1.0.0',
            'installed_at' => now(),
        ]);
    }

    protected function grantBarPermissions(): void
    {
        $this->withinTenant(function (): void {
            foreach ($this->barPermissions() as $permission) {
                Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'api']);
            }

            $this->managementUser->givePermissionTo($this->barPermissions());
        });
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
            base_path('packages/modules/bar/database/migrations/company'),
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
     * Seed an inventory item (with its item type) in the company database so
     * order lines have a real `item_id` to point at.
     */
    protected function seedInventoryItem(string $code): int
    {
        return $this->withinCompany(function () use ($code): int {
            $company = DB::connection('company');

            $typeId = (int) $company->table('item_types')->insertGetId([
                'name' => 'Simple',
                'slug' => 'simple',
                'code' => 'SIMPLE',
                'track_inventory' => true,
                'is_physical' => true,
                'pricing_type' => 'simple',
                'is_active' => true,
                'sort_order' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return (int) $company->table('items')->insertGetId([
                'name' => 'Item '.$code,
                'slug' => 'item-'.strtolower($code),
                'code' => $code,
                'item_type_id' => $typeId,
                'track_inventory' => true,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    protected function authCompany(): static
    {
        return $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) $this->company->id);
    }

    protected function withinCompany(callable $callback): mixed
    {
        return $this->withinTenant(function () use ($callback): mixed {
            config(['tenant.company_id' => $this->company->id]);

            return $callback();
        });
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
