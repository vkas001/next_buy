<?php

declare(strict_types=1);

namespace Tests\Feature\Commissions;

use App\Models\AppModule;
use App\Models\InstalledAppModule;
use App\Services\Modules\ModuleManifestParser;
use App\Services\Tenancy\CompanyContextResolver;
use Closure;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Bootstraps the commissions module + a real sqlite company database for the
 * company-tier commissions API tests.
 *
 * The whole company migration set uses MySQL-only DDL, so this provisions only
 * the sqlite-compatible subset the module needs (mirroring InteractsWithSales
 * Company): foundation, the company reference tables, the sales/accounting/
 * inventory/masters/tax module company migrations (so `sales_documents`,
 * `items` and their foreign keys exist) and the commissions migrations.
 *
 * The company DB is pinned to database/ibiz_comtest_c<id> so this suite never
 * collides with other streams that use database/ibiz_test_c<id>.
 */
trait InteractsWithCommissionsCompany
{
    protected AppModule $commissionsModule;

    protected function installCommissionsModule(): void
    {
        $this->commissionsModule = AppModule::create([
            'key' => 'commissions',
            'module_key' => 'commissions',
            'display_name' => 'Commissions',
            'component_name' => 'TenantCommissions',
            'realms' => ['company'],
            'is_system' => false,
            'is_active' => true,
            'version' => '1.0.0',
            'install_scope' => 'company',
            'multi_instance' => false,
            'required_features' => [],
            'table_prefixes' => ['commission_'],
        ]);

        InstalledAppModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $this->commissionsModule->id,
            'status' => 'enabled',
            'version' => '1.0.0',
            'installed_at' => now(),
        ]);

        $permissions = app(ModuleManifestParser::class)
            ->parsePermissions(base_path('packages/modules/commissions'));

        $this->withinTenant(function () use ($permissions): void {
            foreach ($permissions as $permission) {
                Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'api']);
            }

            $this->managementUser->givePermissionTo($permissions);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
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
        $dbPath = database_path(config('tenancy.database.prefix').$this->tenant->id.'_c'.$companyId);

        DB::purge('company');

        if (is_file($dbPath)) {
            @unlink($dbPath);
        }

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

        Artisan::call('migrate:fresh', [
            '--database' => 'company',
            '--path' => [
                database_path('migrations/tenant/00_foundation'),
                database_path('migrations/tenant/01_company'),
                database_path('migrations/tenant/12_promotion'),
                database_path('migrations/tenant/14_terminal'),
                base_path('packages/modules/accounting/database/migrations/company'),
                base_path('packages/modules/inventory/database/migrations/company'),
                base_path('packages/modules/masters/database/migrations/company'),
                base_path('packages/modules/tax/database/migrations/company'),
                base_path('packages/modules/sales/database/migrations/company'),
                base_path('packages/modules/billing/database/migrations/company'),
                base_path('packages/modules/commissions/database/migrations/company'),
            ],
            '--force' => true,
            '--realpath' => true,
        ]);

        DB::purge('company');
    }

    /**
     * Seed an item type + category (item_group) + item + unit, used by
     * category-scoped rule tests.
     *
     * @return array{item_group_id: int, item_id: int, item_unit_id: int}
     */
    protected function seedItemFixtures(): array
    {
        return $this->onCompany((int) $this->company->id, function (): array {
            $company = DB::connection('company');

            $group = (int) $company->table('item_groups')->insertGetId([
                'name' => 'Beverages',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $type = (int) $company->table('item_types')->insertGetId([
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

            $item = (int) $company->table('items')->insertGetId([
                'name' => 'Cola',
                'slug' => 'cola',
                'code' => 'COLA-1',
                'item_type_id' => $type,
                'item_group_id' => $group,
                'track_inventory' => true,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $unit = (int) $company->table('item_units')->insertGetId([
                'item_id' => $item,
                'name' => 'Piece',
                'short_name' => 'pc',
                'conversion_factor' => 1,
                'is_main' => true,
                'is_active' => true,
                'category' => 'count',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return ['item_group_id' => $group, 'item_id' => $item, 'item_unit_id' => $unit];
        });
    }

    /**
     * Insert a posted sales document (and optional lines) directly, without the
     * posting pipeline. Returns the document id.
     *
     * @param  array<int, array{item_id: int, item_unit_id: int, quantity: float, unit_price: int, discount_amount?: int}>  $lines
     */
    protected function makePostedSale(int $employeeId, int $totalMinor, string $date, array $lines = []): int
    {
        return $this->onCompany((int) $this->company->id, function () use ($employeeId, $totalMinor, $date, $lines): int {
            $company = DB::connection('company');

            $documentId = (int) $company->table('sales_documents')->insertGetId([
                'document_number' => 'INV-'.uniqid(),
                'document_status' => 'posted',
                'document_date' => $date,
                'created_by_user_id' => $employeeId,
                'subtotal' => $totalMinor,
                'total_amount' => $totalMinor,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($lines as $line) {
                $company->table('sales_document_items')->insert([
                    'sales_document_id' => $documentId,
                    'item_id' => $line['item_id'],
                    'item_unit_id' => $line['item_unit_id'],
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['unit_price'],
                    'discount_amount' => $line['discount_amount'] ?? 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return $documentId;
        });
    }

    /**
     * Give a seller a role in the company DB (Spatie `model_has_roles`).
     */
    protected function assignSellerRole(int $employeeId, int $roleId): void
    {
        $this->onCompany((int) $this->company->id, function () use ($employeeId, $roleId): void {
            DB::connection('company')->table('model_has_roles')->insert([
                'role_id' => $roleId,
                'model_type' => 'App\\Models\\User',
                'model_id' => $employeeId,
            ]);
        });
    }

    /**
     * Run a callback with an active company context (company connection +
     * config('tenant.company_id')).
     */
    protected function onCompany(int $companyId, Closure $callback): mixed
    {
        return $this->withinTenant(function () use ($companyId, $callback): mixed {
            app(CompanyContextResolver::class)->resolve($companyId);

            try {
                return $callback();
            } finally {
                app(CompanyContextResolver::class)->clear();
            }
        });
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

        foreach (glob(database_path(config('tenancy.database.prefix').$this->tenant->id.'_c*')) ?: [] as $file) {
            @unlink($file);
        }
    }
}
