<?php

declare(strict_types=1);

namespace Tests\Feature\Hospitality;

use App\Models\AppModule;
use App\Models\InstalledAppModule;
use Ibiz\Modules\Hospitality\HospitalityServiceProvider;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

/**
 * Bootstraps the hospitality module + a real sqlite company database for the
 * company-tier hospitality API tests (mirrors the appointments/hrm harnesses).
 *
 * The full company migration set uses MySQL-only DDL, so this provisions only
 * the sqlite-compatible subset the hospitality tables need: foundation,
 * 01_company reference tables and the hospitality module.
 */
trait InteractsWithHospitalityCompany
{
    protected AppModule $hospitalityModule;

    /**
     * Permissions owned by the hospitality module; mirrored from
     * packages/modules/hospitality/payloads/permissions.yaml.
     *
     * @var array<int, string>
     */
    protected array $hospitalityPermissions = [
        'hotel_room_type:view',
        'hotel_room_type:create',
        'hotel_room_type:edit',
        'hotel_room_type:delete',
        'hotel_room:view',
        'hotel_room:create',
        'hotel_room:edit',
        'hotel_room:delete',
        'hotel_rate_plan:view',
        'hotel_rate_plan:create',
        'hotel_rate_plan:edit',
        'hotel_rate_plan:delete',
        'hotel_folio:view',
        'hotel_folio:create',
        'hotel_folio:add_line',
        'hotel_folio:close',
        'hotel_folio:post_invoice',
    ];

    protected function installHospitalityModule(): void
    {
        $this->registerHospitalityAutoloader();

        // The package is not yet in composer's discovered-provider manifest in
        // this workspace, so register it explicitly when it is not discovered.
        if ($this->app->getProvider(HospitalityServiceProvider::class) === null) {
            $this->app->register(HospitalityServiceProvider::class);
        }

        $this->hospitalityModule = AppModule::create([
            'key' => 'hospitality',
            'module_key' => 'hospitality',
            'display_name' => 'Hospitality',
            'component_name' => 'TenantHospitality',
            'realms' => ['company'],
            'is_system' => false,
            'is_active' => true,
            'bundle_url' => 'modules/hospitality/1.0.0/bundle.js',
            'version' => '1.0.0',
            'min_kernel_version' => '2.0.0',
            'min_app_version' => '2.0.0',
            'install_scope' => 'company',
            'multi_instance' => false,
            'required_features' => [],
            'table_prefixes' => ['hotel_'],
        ]);

        InstalledAppModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $this->hospitalityModule->id,
            'status' => 'enabled',
            'version' => '1.0.0',
            'installed_at' => now(),
        ]);
    }

    /**
     * Map the module namespace straight at the package source. Needed only
     * while `ibiz/hospitality-module` is not yet in composer's autoload map
     * (i.e. before `composer require` is run); harmless afterwards.
     */
    protected function registerHospitalityAutoloader(): void
    {
        spl_autoload_register(static function (string $class): void {
            $prefix = 'Ibiz\\Modules\\Hospitality\\';

            if (! str_starts_with($class, $prefix)) {
                return;
            }

            $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
            $path = base_path('packages/modules/hospitality/src/'.$relative.'.php');

            if (is_file($path)) {
                require_once $path;
            }
        });
    }

    /**
     * Grant the hospitality permissions to the management user (the base
     * TenantTestCase only seeds the PermissionRegistry set, which does not yet
     * include module-specific hospitality permissions).
     */
    protected function grantHospitalityPermissions(): void
    {
        $this->withinTenant(function (): void {
            foreach ($this->hospitalityPermissions as $permission) {
                Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'api']);
            }

            $this->managementUser->givePermissionTo($this->hospitalityPermissions);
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

        Artisan::call('migrate', [
            '--database' => 'company',
            '--path' => [
                database_path('migrations/tenant/00_foundation'),
                database_path('migrations/tenant/01_company'),
                base_path('packages/modules/hospitality/database/migrations/company'),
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
