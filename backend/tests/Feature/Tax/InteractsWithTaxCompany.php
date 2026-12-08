<?php

declare(strict_types=1);

namespace Tests\Feature\Tax;

use App\Models\AppModule;
use App\Models\InstalledAppModule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Bootstraps the tax module + a real sqlite company database for the
 * company-tier tax API tests.
 *
 * The full company migration set uses MySQL-only DDL, so — mirroring the
 * purchase/inventory company tests — this provisions only the
 * sqlite-compatible subset needed for the tax tables and their foreign keys:
 * foundation, the 01_company reference tables (branches, fiscal years,
 * tax_return_periods), the masters company migrations (tax_categories) and the
 * tax module company migrations (tax_rate_changes, local_taxes).
 */
trait InteractsWithTaxCompany
{
    protected AppModule $taxModule;

    /**
     * Register + install the tax module for the test tenant so the
     * module.enabled:tax gate passes.
     */
    protected function installTaxModule(): void
    {
        $this->taxModule = AppModule::create([
            'key' => 'tax',
            'module_key' => 'tax',
            'display_name' => 'Tax',
            'component_name' => 'TenantTaxCategories',
            'realms' => ['company'],
            'is_system' => true,
            'is_active' => true,
            'bundle_url' => 'modules/tax/1.0.0/bundle.js',
            'version' => '1.0.0',
            'min_kernel_version' => '2.0.0',
            'min_app_version' => '2.0.0',
            'install_scope' => 'company',
            'multi_instance' => false,
            'required_features' => [],
        ]);

        InstalledAppModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $this->taxModule->id,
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
            base_path('packages/modules/masters/database/migrations/company'),
            base_path('packages/modules/tax/database/migrations/company'),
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
