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
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Employee (company-DB) auth against a REAL MySQL tenant + company database.
 *
 * Bootstrap is expensive (full tenant + company provisioning), so all
 * scenarios run sequentially inside one test against the same fixture. The
 * company context is host-resolved in production; tests simulate it by
 * setting config('tenant.company_id') (what InitializeTenancyByHeader sets
 * on a bound company domain).
 *
 * @group mysql  â€” real-MySQL provisioning conflicts with the shared sqlite
 *                 RefreshDatabase state; run with `php artisan test --group=mysql`.
 */
class CompanyAuthTest extends TestCase
{
    use RefreshDatabase;

    private const SERVER_CONN = 'mysql_server_auth';

    private const TENANT_ID = 'auth_tenant';

    private const TENANT_DB = 'ibiz_auth_tenant';

    private const COMPANY_ID = 1;

    private const EMPLOYEE_PASSWORD = 'employee123';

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
            'name' => 'Auth Test Tenant',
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
                'name' => 'Auth Co',
                'date_type' => 'AD',
                'is_active' => true,
            ]);
            app(CompanyDatabaseManager::class)->provision(self::COMPANY_ID, self::TENANT_ID, 'Auth Co');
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

    protected function tearDown(): void
    {
        // Restore the global tenancy template so this test's MySQL wiring does
        // not leak into the sqlite suite (RefreshDatabase uses the default
        // connection; a stale template_tenant_connection corrupts later runs).
        Config::set('tenancy.database.template_tenant_connection', null);
        unset(config('database.connections')['mysql_server_auth']);

        parent::tearDown();
    }

    private function createEmployee(string $username = 'cashier'): int
    {
        tenancy()->initialize($this->tenant);
        try {
            app(CompanyDatabaseManager::class)->setCompanyConnection(self::COMPANY_ID, self::TENANT_ID);
            config(['tenant.company_id' => self::COMPANY_ID]);

            return (int) CompanyUser::create([
                'name' => 'Cashier One',
                'username' => $username,
                'email' => $username.'@company.test',
                'password' => self::EMPLOYEE_PASSWORD,
                'is_active' => true,
            ])->id;
        } finally {
            tenancy()->end();
        }
    }

    private function login(string $username = 'cashier'): TestResponse
    {
        config(['tenant.company_id' => self::COMPANY_ID]);

        return $this->withHeader('X-Tenant-ID', self::TENANT_ID)
            ->postJson('/api/tenant/company-auth/login', [
                'username' => $username,
                'password' => self::EMPLOYEE_PASSWORD,
            ]);
    }

    public function test_employee_auth_scenarios(): void
    {
        $this->createEmployee();

        // 1. Login returns a company-scoped token + branches.
        $login = $this->login();
        $login->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('tenant_id', self::TENANT_ID)
            ->assertJsonPath('company.id', self::COMPANY_ID)
            ->assertJsonPath('company.name', 'Auth Co')
            ->assertJsonPath('user.username', 'cashier')
            ->assertJsonStructure(['token', 'branches', 'roles', 'permissions']);

        $token = $login->json('token');

        // 2. me() with the employee token resolves the employee.
        config(['tenant.company_id' => self::COMPANY_ID]);
        $this->withHeader('X-Tenant-ID', self::TENANT_ID)
            ->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/tenant/company-auth/me')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.company.id', self::COMPANY_ID)
            ->assertJsonPath('data.user.username', 'cashier');

        // 3. Collision: a tenant DB user with the same numeric id must NOT be
        // resolved for the employee token (design D3).
        $employeeId = (int) CompanyUser::where('username', 'cashier')->firstOrFail()->id;
        tenancy()->initialize($this->tenant);
        try {
            User::query()->forceCreate([
                'id' => $employeeId,
                'name' => 'Tenant User Collision',
                'username' => 'tenantcollide',
                'email' => 'tenantcollide@tenant.test',
                'password' => Hash::make('unrelated'),
                'is_active' => true,
            ]);
        } finally {
            tenancy()->end();
        }

        config(['tenant.company_id' => self::COMPANY_ID]);
        $this->withHeader('X-Tenant-ID', self::TENANT_ID)
            ->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/tenant/company-auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.username', 'cashier')
            ->assertJsonPath('data.user.name', 'Cashier One');

        // 4. Fail closed without a host-resolved company context.
        config(['tenant.company_id' => null]);
        $this->withHeader('X-Tenant-ID', self::TENANT_ID)
            ->postJson('/api/tenant/company-auth/login', [
                'username' => 'cashier',
                'password' => self::EMPLOYEE_PASSWORD,
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        // 5. Employee token rejected on the wrong company.
        config(['tenant.company_id' => 999]);
        $this->withHeader('X-Tenant-ID', self::TENANT_ID)
            ->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/tenant/company-auth/me')
            ->assertForbidden();
    }
}
