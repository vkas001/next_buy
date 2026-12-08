<?php

declare(strict_types=1);

namespace Tests\Feature\Accounting;

use App\Models\Company;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AccessControl\PermissionRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Tenant bootstrap for the accounting bank-reconciliation tests.
 *
 * Mirrors Tests\TenantTestCase but pins a DISTINCT tenant id (`bktest`) so its
 * sqlite tenant file (database/ibiz_bktest) never collides with the shared
 * database/ibiz_test used by other suites running in the same worktree
 * (see .ai/rules/tests.md).
 */
abstract class BankReconciliationTenantTestCase extends TestCase
{
    use RefreshDatabase;

    protected const TENANT_ID = 'bktest';

    protected Tenant $tenant;

    protected User $managementUser;

    protected string $authToken;

    protected Company $company;

    protected Role $managerRole;

    protected Role $accountantRole;

    protected function setUp(): void
    {
        parent::setUp();

        $this->deleteTenantDatabaseFile();

        $this->tenant = Tenant::create([
            'id' => self::TENANT_ID,
            'name' => 'Accounting Bank Recon Test Tenant',
            'is_active' => true,
        ]);

        tenancy()->initialize($this->tenant);

        try {
            Artisan::call('migrate', config('tenancy.migration_parameters'));

            $this->managementUser = User::factory()->create([
                'name' => 'Mgmt Admin',
                'username' => 'mgmtadmin',
                'email' => 'mgmt@example.com',
                'is_active' => true,
            ]);

            $registry = PermissionRegistry::all();
            $legacy = ['manage users', 'manage roles', 'manage-companies', 'manage-company-settings', 'view-companies', 'view reports'];
            foreach (array_merge($registry, $legacy) as $permission) {
                Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'api']);
            }
            $this->managementUser->syncPermissions(array_merge($registry, $legacy));

            $token = $this->managementUser->createToken('auth_token');
            $token->token->forceFill(['tenant_id' => $this->tenant->id])->save();
            $this->authToken = $token->accessToken;

            $this->company = Company::create([
                'name' => 'Accounting Test Company',
                'date_type' => 'AD',
            ]);
            $this->managerRole = Role::firstOrCreate(['name' => 'Manager', 'guard_name' => 'api']);
            $this->accountantRole = Role::firstOrCreate(['name' => 'Accountant', 'guard_name' => 'api']);
        } finally {
            tenancy()->end();
        }
    }

    protected function tearDown(): void
    {
        tenancy()->end();
        DB::purge('tenant');
        $this->deleteTenantDatabaseFile();

        parent::tearDown();
    }

    protected function deleteTenantDatabaseFile(): void
    {
        @unlink(database_path(
            config('tenancy.database.prefix').self::TENANT_ID.config('tenancy.database.suffix')
        ));
    }

    protected function withinTenant(\Closure $callback): mixed
    {
        tenancy()->initialize($this->tenant);

        try {
            return $callback();
        } finally {
            tenancy()->end();
        }
    }

    protected function actingAsManagementUser(): static
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $this->withHeader('X-Tenant-ID', $this->tenant->id)
            ->withToken($this->authToken);
    }
}
