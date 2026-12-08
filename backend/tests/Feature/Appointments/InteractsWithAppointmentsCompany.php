<?php

declare(strict_types=1);

namespace Tests\Feature\Appointments;

use App\Models\AppModule;
use App\Models\InstalledAppModule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Bootstraps the appointments module + a real sqlite company database for the
 * company-tier appointments API tests (mirrors the parties/numbering harness).
 *
 * The full company migration set uses MySQL-only DDL, so this provisions only
 * the sqlite-compatible subset the appointment tables need: foundation,
 * 01_company reference tables, masters (numbering) and the appointments module.
 */
trait InteractsWithAppointmentsCompany
{
    protected AppModule $appointmentsModule;

    protected function installAppointmentsModule(): void
    {
        $this->appointmentsModule = AppModule::create([
            'key' => 'appointments',
            'module_key' => 'appointments',
            'display_name' => 'Appointments',
            'component_name' => 'TenantAppointments',
            'realms' => ['company'],
            'is_system' => true,
            'is_active' => true,
            'bundle_url' => 'modules/appointments/1.0.0/bundle.js',
            'version' => '1.0.0',
            'min_kernel_version' => '2.0.0',
            'min_app_version' => '2.0.0',
            'install_scope' => 'company',
            'multi_instance' => false,
            'required_features' => [],
        ]);

        InstalledAppModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $this->appointmentsModule->id,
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
            base_path('packages/modules/appointments/database/migrations/company'),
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
