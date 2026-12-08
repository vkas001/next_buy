<?php

namespace Tests;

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

/**
 * Base for feature tests that exercise tenant-routed API endpoints.
 *
 * Bootstraps a real tenant database (sqlite file) with the tenant-tier
 * migrations (00_foundation + 01_tenant), then initializes tenancy so the
 * default connection — and every model, including Spatie's — resolves to
 * the tenant database, mirroring what InitializeTenancyByHeader does for a
 * live request carrying X-Tenant-ID.
 *
 * Passport is pinned to the `sqlite` connection via PASSPORT_CONNECTION in
 * phpunit.xml so OAuth tokens live in the central database and survive the
 * tenancy default-connection swap.
 */
abstract class TenantTestCase extends TestCase
{
    use RefreshDatabase;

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
            'id' => 'test',
            'name' => 'Test Tenant',
            'is_active' => true,
        ]);

        tenancy()->initialize($this->tenant);

        try {
            // The default connection now points at the tenant database, so a
            // plain `migrate` with the configured tenant paths seeds it. This
            // must NOT be tenants:migrate-fresh — that command drops tables on
            // the central connection and collides with RefreshDatabase's open
            // transaction.
            Artisan::call('migrate', config('tenancy.migration_parameters'));

            $this->managementUser = User::factory()->create([
                'name' => 'Mgmt Admin',
                'username' => 'mgmtadmin',
                'email' => 'mgmt@example.com',
                'is_active' => true,
            ]);

            // Full-access admin: the management user holds every permission in
            // the registry (like a provisioned owner's Super Admin bundle) so
            // route-level `permission:` gating evaluates to allowed. Also carry
            // the legacy permissions that the RolePermissionSeeder assigns to
            // Super Admin (manage users, manage-companies, etc.).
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
                'name' => 'Test Company',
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

    /**
     * The sqlite tenant database is a plain file (database_path('ibiz_test'))
     * and is not covered by RefreshDatabase's central transaction — delete it
     * so every test starts from an empty tenant database.
     */
    protected function deleteTenantDatabaseFile(): void
    {
        @unlink(database_path(
            config('tenancy.database.prefix').'test'.config('tenancy.database.suffix')
        ));
    }

    /**
     * Run a callback with tenancy initialized to the test tenant (the default
     * connection points at the tenant database inside the callback).
     */
    protected function withinTenant(\Closure $callback): mixed
    {
        tenancy()->initialize($this->tenant);

        try {
            return $callback();
        } finally {
            tenancy()->end();
        }
    }

    /**
     * Request builder pre-configured with the tenant header and a bearer
     * token whose tenant claim matches the initialized tenant.
     */
    protected function actingAsManagementUser(): static
    {
        // Each test rebuilds the tenant DB; clear Spatie's global permission
        // cache so `permission:` middleware sees the freshly seeded set.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $this->withHeader('X-Tenant-ID', $this->tenant->id)
            ->withToken($this->authToken);
    }
}
