<?php

declare(strict_types=1);

namespace Tests\Feature\School;

use App\Models\AppModule;
use App\Models\InstalledAppModule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

/**
 * Bootstraps the school module + a real sqlite company database for the
 * company-tier school API tests (mirrors the appointments/hrm harnesses).
 *
 * The full company migration set uses MySQL-only DDL, so this provisions only
 * the sqlite-compatible subset the school tables need: foundation, 01_company
 * reference tables and the school module company migrations.
 */
trait InteractsWithSchoolCompany
{
    protected AppModule $schoolModule;

    /** @var array<int, string> */
    protected array $schoolPermissions = [
        'school:academic_year:view',
        'school:academic_year:create',
        'school:academic_year:edit',
        'school:academic_year:delete',
        'school:class:view',
        'school:class:create',
        'school:class:edit',
        'school:class:delete',
        'school:section:view',
        'school:section:create',
        'school:section:edit',
        'school:section:delete',
        'school:subject:view',
        'school:subject:create',
        'school:subject:edit',
        'school:subject:delete',
        'school:section_subject:view',
        'school:section_subject:create',
        'school:section_subject:edit',
        'school:section_subject:delete',
        'school:student:view',
        'school:student:create',
        'school:student:edit',
        'school:student:delete',
        'school:student:enroll',
        'school:student:promote',
        'school:attendance:view',
        'school:attendance:record',
        'school:attendance:bulk_mark',
        'school:attendance_settings:view',
        'school:attendance_settings:edit',
        'school:holiday:view',
        'school:holiday:create',
        'school:holiday:edit',
        'school:holiday:delete',
        'school:attendance_leave:view',
        'school:attendance_leave:create',
        'school:attendance_leave:decide',
        'school:admission:view',
        'school:admission:create',
        'school:admission:edit',
        'school:admission:delete',
        'school:examination:view',
        'school:examination:create',
        'school:examination:edit',
        'school:examination:delete',
        'school:grading_scheme:view',
        'school:grading_scheme:create',
        'school:grading_scheme:edit',
        'school:grading_scheme:delete',
        'school:exam_result:view',
        'school:exam_subject:view',
        'school:exam_subject:create',
        'school:exam_subject:edit',
        'school:exam_subject:delete',
        'school:exam_mark:view',
        'school:exam_mark:record',
        'school:fee_head:view',
        'school:fee_head:create',
        'school:fee_head:edit',
        'school:fee_head:delete',
        'school:fee_structure:view',
        'school:fee_structure:create',
        'school:fee_structure:delete',
        'school:fee_invoice:view',
        'school:fee_invoice:create',
        'school:fee_invoice:record_payment',
        'school:fee_invoice:cancel',
        'school:timetable:view',
        'school:timetable:create',
        'school:timetable:edit',
        'school:timetable:delete',
        'school:transport:view',
        'school:transport:create',
        'school:transport:edit',
        'school:transport:delete',
        'school:transport:assign',
        'school:hostel:view',
        'school:hostel:create',
        'school:hostel:edit',
        'school:hostel:delete',
        'school:hostel:allocate',
    ];

    protected function installSchoolModule(): void
    {
        $this->schoolModule = AppModule::create([
            'key' => 'school',
            'module_key' => 'school',
            'display_name' => 'School',
            'component_name' => 'TenantSchool',
            'realms' => ['company'],
            'is_system' => false,
            'is_active' => true,
            'bundle_url' => 'modules/school/1.0.0/bundle.js',
            'version' => '1.0.0',
            'min_kernel_version' => '2.0.0',
            'min_app_version' => '2.0.0',
            'install_scope' => 'company',
            'multi_instance' => false,
            'required_features' => [],
            'table_prefixes' => ['school_'],
        ]);

        InstalledAppModule::create([
            'tenant_id' => $this->tenant->id,
            'app_module_id' => $this->schoolModule->id,
            'status' => 'enabled',
            'version' => '1.0.0',
            'installed_at' => now(),
        ]);
    }

    /**
     * The school module is not part of the core PermissionRegistry, so seed its
     * permissions and grant them to the management user (mirrors what tenant
     * provisioning does for an owner's Super Admin bundle).
     */
    protected function grantSchoolPermissionsToManagementUser(): void
    {
        $this->withinTenant(function (): void {
            foreach ($this->schoolPermissions as $permission) {
                Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'api']);
            }

            $this->managementUser->givePermissionTo($this->schoolPermissions);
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
        $dbPath = $this->tenantDatabasePath().'_c'.$companyId;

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
                base_path('packages/modules/masters/database/migrations/company'),
                base_path('packages/modules/tax/database/migrations/company'),
                base_path('packages/modules/accounting/database/migrations/company'),
                base_path('packages/modules/school/database/migrations/company'),
            ],
            '--force' => true,
            '--realpath' => true,
        ]);

        $this->seedSchoolChart();

        DB::purge('company');
    }

    /**
     * Seed the minimal chart the fee posting resolves against
     * (`company_accounts` code/alias), mirroring the universal codes the
     * accounting bootstrap creates for every company.
     */
    protected function seedSchoolChart(): void
    {
        $now = now();

        $accounts = [
            ['code' => 'SUNDRY_DEBTORS', 'alias' => 'Sundry Debtors'],
            ['code' => 'SERVICE_SALES', 'alias' => 'Service Sales'],
            ['code' => 'CASH', 'alias' => 'Cash Account'],
            ['code' => 'BANK', 'alias' => 'Bank Account'],
        ];

        foreach ($accounts as $index => $account) {
            $exists = DB::connection('company')->table('company_accounts')
                ->where('code', $account['code'])->exists();

            if ($exists) {
                continue;
            }

            DB::connection('company')->table('company_accounts')->insert([
                'account_id' => $index + 1,
                'code' => $account['code'],
                'alias' => $account['alias'],
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    protected function authCompany(): static
    {
        return $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) $this->company->id);
    }

    /**
     * Run a callback with an active company context so CompanyScoped models
     * read/write the right company database outside an HTTP request.
     */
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

        foreach (glob($this->tenantDatabasePath().'_c*') ?: [] as $file) {
            @unlink($file);
        }
    }

    /**
     * The tenant sqlite file path, derived from the active test tenant id so a
     * dedicated-id harness (e.g. `schtest` → database/ibiz_schtest) never
     * collides with the shared database/ibiz_test used by other suites.
     */
    protected function tenantDatabasePath(): string
    {
        return database_path(
            config('tenancy.database.prefix').$this->tenant->id.config('tenancy.database.suffix')
        );
    }
}
