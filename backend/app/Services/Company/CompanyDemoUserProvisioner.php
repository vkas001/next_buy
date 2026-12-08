<?php

declare(strict_types=1);

namespace App\Services\Company;

use App\Models\Company;
use App\Models\Tenant;
use App\Services\Tenancy\CompanyDatabaseManager;
use Ibiz\Modules\Setup\Models\CompanyUser;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Throwable;

/**
 * Seeds the per-company demo employee used for company-domain logins.
 *
 * Shared by the batch `TenantSeeder` and the single-company provisioning
 * worker (`tenants:provision-company`) so both paths create the same login.
 * Employee isolation is by database, so the same username is reused per
 * company; the company context must be active on entry (the caller sets it,
 * and this service re-asserts it defensively before writing).
 *
 * Idempotent via firstOrCreate on the unique username.
 */
class CompanyDemoUserProvisioner
{
    public function __construct(
        protected CompanyDatabaseManager $companyDatabaseManager,
    ) {}

    /**
     * Create the demo `employee` user in the company database (if missing) and
     * grant it the company's Super Admin role.
     */
    public function ensure(Company $company, Tenant $tenant): void
    {
        $this->companyDatabaseManager->setCompanyConnection((int) $company->id, $tenant->id);
        config(['tenant.company_id' => $company->id]);

        $attributes = [
            'name' => 'Employee - '.$company->name,
            'username' => 'employee',
            'email' => 'employee@'.($company->alias ?? Str::slug($company->name)).'.test',
            // Plaintext — hashed once by the CompanyUser `hashed` cast.
            // Hash::make here would double-hash and corrupt the password.
            'password' => 'password123',
            'is_active' => true,
            'can_manage_all_branches' => true,
        ];

        CompanyUser::on('company')->firstOrCreate(['username' => 'employee'], $attributes);

        // Assign the Super Admin role so the demo employee holds all
        // permissions. Spatie's assignRole('name') resolves the Role model via
        // the default connection (tenant), but the role exists only in the
        // company DB — so we must find the Role on the 'company' connection
        // and pass the instance to assignRole, which then uses the CompanyUser
        // connection for the pivot insert.
        try {
            $role = Role::on('company')->where('name', 'Super Admin')->first();

            if ($role) {
                CompanyUser::on('company')
                    ->where('username', 'employee')
                    ->first()
                    ?->assignRole($role);
            }
        } catch (Throwable) {
            // Role may not exist yet if this ran before RolePermissionSeeder —
            // fail silently; the employee can still log in but won't see
            // permission-gated apps.
        }

        // Clear the Spatie permission cache so subsequent API calls (e.g.
        // /me, /auth/me) pick up the new role assignment immediately.
        try {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        } catch (Throwable) {
            // Not critical if the registrar is not yet booted.
        }
    }
}
