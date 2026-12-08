<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\CompanyDatabaseManager;
use Ibiz\Modules\Setup\Models\CompanyUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Management-user company access mints a company-scoped token for a company-DB
 * mirror identity.
 *
 * Runs against a REAL MySQL tenant + company database (full company
 * provisioning), so the mirror's roles/permissions resolve inside the company
 * database — the whole point of the change.
 *
 * @group mysql — real-MySQL provisioning conflicts with the shared sqlite
 *                 RefreshDatabase state; run with `php artisan test --group=mysql`.
 */
class ManagementCompanyMirrorTest extends TestCase
{
    use RefreshDatabase;

    private const SERVER_CONN = 'mysql_server_mirror';

    private const TENANT_ID = 'mirror_tenant';

    private const TENANT_DB = 'ibiz_mirror_tenant';

    private const COMPANY_ID = 1;

    protected Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('database.connections.'.self::SERVER_CONN, $this->serverConfig());
        Config::set('tenancy.database.template_tenant_connection', self::SERVER_CONN);
        DB::purge(self::SERVER_CONN);

        $server = DB::connection(self::SERVER_CONN);
        $server->statement('DROP DATABASE IF EXISTS `'.self::TENANT_DB.'`');
        $server->statement('DROP DATABASE IF EXISTS `'.self::TENANT_DB.'_c'.self::COMPANY_ID.'`');

        $this->tenant = Tenant::create([
            'id' => self::TENANT_ID,
            'name' => 'Mirror Test Tenant',
            'is_active' => true,
        ]);

        tenancy()->initialize($this->tenant);
        try {
            Artisan::call('migrate', config('tenancy.migration_parameters'));
        } finally {
            tenancy()->end();
        }

        tenancy()->initialize($this->tenant);
        try {
            Company::create([
                'name' => 'Mirror Co',
                'date_type' => 'AD',
                'is_active' => true,
            ]);
            app(CompanyDatabaseManager::class)->provision(
                self::COMPANY_ID,
                self::TENANT_ID,
                'Mirror Co',
            );
        } finally {
            tenancy()->end();
        }

        $this->beforeApplicationDestroyed(function () {
            try {
                tenancy()->end();
            } catch (\Throwable) {
            }
            try {
                $server = DB::connection(self::SERVER_CONN);
                $server->statement('DROP DATABASE IF EXISTS `'.self::TENANT_DB.'`');
                $server->statement('DROP DATABASE IF EXISTS `'.self::TENANT_DB.'_c'.self::COMPANY_ID.'`');
            } catch (\Throwable) {
            }
        });
    }

    protected function tearDown(): void
    {
        Config::set('tenancy.database.template_tenant_connection', null);
        unset(config('database.connections')[self::SERVER_CONN]);

        parent::tearDown();
    }

    private function serverConfig(): array
    {
        return [
            'driver' => 'mysql',
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => null,
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
        ];
    }

    public function test_management_user_company_access_uses_mirror_identity(): void
    {
        // 1. Seed a management user, a tenant role, and an assignment.
        [$userId, $managementToken] = $this->createManagementUserWithAssignment();

        // 2. Entering the company mints a company-scoped token for the mirror.
        $activate = $this->withHeader('X-Tenant-ID', self::TENANT_ID)
            ->withToken($managementToken)
            ->postJson('/api/tenant/companies/'.self::COMPANY_ID.'/activate');

        if ($activate->status() !== 200) {
            $this->fail('activate failed: '.$activate->status().' '.$activate->getContent());
        }

        $activate->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.role', 'Manager')
            ->assertJsonStructure(['data' => ['token', 'roles', 'permissions', 'user']]);

        $companyToken = $activate->json('data.token');
        $this->assertIsString($companyToken);
        $this->assertNotSame('', $companyToken);

        // 3. The mirror exists in the company DB, mapped by tenant user id and
        //    carrying the company-DB role of the same name.
        [$mirrorId, $mirrorUsername] = $this->withinCompany(function () use ($userId): array {
            $mirror = CompanyUser::on('company')
                ->where('management_user_id', $userId)
                ->first();

            $this->assertNotNull($mirror, 'Mirror CompanyUser was not created.');
            $this->assertTrue($mirror->can_manage_all_branches);
            $this->assertTrue(
                $mirror->getRoleNames()->contains('Manager'),
                'Mirror was not assigned the mapped company role.',
            );

            return [(int) $mirror->id, (string) $mirror->username];
        });

        // 4. The company token resolves the mirror on a company-auth route and
        //    reports company-DB roles/permissions.
        $me = $this->withHeader('X-Tenant-ID', self::TENANT_ID)
            ->withHeader('X-Company-ID', (string) self::COMPANY_ID)
            ->withToken($companyToken)
            ->getJson('/api/tenant/company-auth/me');

        if ($me->status() !== 200) {
            $this->fail('company-auth/me failed: '.$me->status().' '.$me->getContent());
        }

        $me->assertOk()
            ->assertJsonPath('data.user.username', $mirrorUsername)
            ->assertJsonPath('data.company.id', self::COMPANY_ID);

        // 5. Mirror accounts can never password-login, even with a valid hash
        //    written directly into the company DB.
        $this->withinCompany(function () use ($mirrorId): void {
            DB::connection('company')
                ->table('users')
                ->where('id', $mirrorId)
                ->update(['password' => Hash::make('known-secret-123')]);
        });

        $this->withHeader('X-Tenant-ID', self::TENANT_ID)
            ->withHeader('X-Company-ID', (string) self::COMPANY_ID)
            ->postJson('/api/tenant/company-auth/login', [
                'username' => $mirrorUsername,
                'password' => 'known-secret-123',
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        // 6. Revoking the assignment disables the mirror. Forget the guards so
        //    the previous company-token request's rebound user does not leak
        //    into this request (the app instance is reused across test requests).
        $this->app['auth']->forgetGuards();

        $revoke = $this->withHeader('X-Tenant-ID', self::TENANT_ID)
            ->withToken($managementToken)
            ->deleteJson('/api/tenant/users/'.$userId.'/assignments/'.self::COMPANY_ID);

        if ($revoke->status() !== 200) {
            $this->fail('revoke failed: '.$revoke->status().' '.$revoke->getContent());
        }

        $revoke->assertOk();

        $this->withinCompany(function () use ($userId): void {
            $mirror = CompanyUser::on('company')
                ->where('management_user_id', $userId)
                ->first();

            $this->assertNotNull($mirror);
            $this->assertFalse((bool) $mirror->is_active);
        });
    }

    /**
     * @return array{0: int, 1: string}
     */
    private function createManagementUserWithAssignment(): array
    {
        return $this->withinTenant(function (): array {
            /** @var User $user */
            $user = User::create([
                'name' => 'Ops Manager',
                'username' => 'opsmanager',
                'email' => 'ops@tenant.test',
                'password' => 'password123',
                'is_active' => true,
            ]);

            $role = Role::firstOrCreate(['name' => 'Manager', 'guard_name' => 'api']);

            // The assignment routes are gated by `permission:users:edit`.
            Permission::firstOrCreate(['name' => 'users:edit', 'guard_name' => 'api']);
            $user->givePermissionTo('users:edit');
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            $user->companyAssignments()->create([
                'company_id' => self::COMPANY_ID,
                'role_id' => $role->id,
            ]);

            $token = $user->createToken('auth_token');
            $token->token->forceFill(['tenant_id' => self::TENANT_ID])->save();

            return [(int) $user->id, $token->accessToken];
        });
    }

    private function withinTenant(\Closure $callback): mixed
    {
        tenancy()->initialize($this->tenant);

        try {
            return $callback();
        } finally {
            tenancy()->end();
        }
    }

    /**
     * Run a callback with the company connection activated (mirrors what the
     * resolve.tenant.scope middleware does for a company request).
     */
    private function withinCompany(\Closure $callback): mixed
    {
        tenancy()->initialize($this->tenant);

        try {
            app(CompanyDatabaseManager::class)->setCompanyConnection(
                self::COMPANY_ID,
                self::TENANT_ID,
            );
            config(['tenant.company_id' => self::COMPANY_ID]);

            return $callback();
        } finally {
            config(['tenant.company_id' => null]);
            DB::purge('company');
            tenancy()->end();
        }
    }
}
