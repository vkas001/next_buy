<?php

declare(strict_types=1);

namespace Tests\Feature\Sales;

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
 * Tenant bootstrap for the S5 held/layaway + Z-Report sales tests.
 *
 * Mirrors Tests\TenantTestCase, but pins a DISTINCT tenant id (`salestest`) so
 * its sqlite tenant file (database/ibiz_salestest) and company database
 * (database/ibiz_salestest_c<id>) never collide with the shared
 * database/ibiz_test that other suites in the same worktree use. Concurrent
 * tenant-tier runs otherwise lock ibiz_test and fail with "Database ibiz_test
 * already exists". Runs are safe under `php artisan test --parallel`.
 */
abstract class SalesTenantTestCase extends TestCase
{
    use RefreshDatabase;

    protected const TENANT_ID = 'salestest';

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
            'id' => static::TENANT_ID,
            'name' => 'Sales Test Tenant',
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
                'name' => 'Sales Test Company',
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
            config('tenancy.database.prefix').static::TENANT_ID.config('tenancy.database.suffix')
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
