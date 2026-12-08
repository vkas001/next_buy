<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\CompanyDatabaseManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Company-side employee creation against a REAL MySQL tenant database
 * (stancl template_tenant_connection pointed at a server-level connection),
 * because the company connection inherits the tenant template's driver and
 * sqlite cannot represent the provisioned company schema.
 *
 * Bootstrap is expensive (full tenant + company provisioning), so all
 * scenarios run sequentially inside one test against the same fixture.
 *
 * @group mysql  — real-MySQL provisioning conflicts with the shared sqlite
 *                 RefreshDatabase state; run with `php artisan test --group=mysql`.
 */
class CompanyUserCreationTest extends TestCase
{
    use RefreshDatabase;

    private const SERVER_CONN = 'mysql_server';

    private const TENANT_ID = 'test_tenant';

    private const TENANT_DB = 'ibiz_test_tenant';

    private const COMPANY_ID = 1;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('database.connections.'.self::SERVER_CONN, $this->serverConfig());
        Config::set('tenancy.database.template_tenant_connection', self::SERVER_CONN);
        DB::purge(self::SERVER_CONN);

        $server = DB::connection(self::SERVER_CONN);
        $server->statement('DROP DATABASE IF EXISTS `'.self::TENANT_DB.'`');
        $server->statement('DROP DATABASE IF EXISTS `'.self::TENANT_DB.'_c'.self::COMPANY_ID.'`');
        // stancl auto-creates the tenant database from the mysql template
        // when the Tenant record is created below.

        $this->tenant = Tenant::create([
            'id' => self::TENANT_ID,
            'name' => 'MySQL Test Tenant',
            'is_active' => true,
        ]);

        tenancy()->initialize($this->tenant);

        try {
            Artisan::call('migrate', config('tenancy.migration_parameters'));

            $managementUser = User::factory()->create([
                'name' => 'Mgmt Admin',
                'username' => 'mgmtadmin',
                'email' => 'mgmt@example.com',
                'is_active' => true,
            ]);
            // Employee management is gated by `permission:users:*` (RBAC route
            // gating) + the `company:view` group gate; `manage users` covers
            // branch sync.
            $managementUser->givePermissionTo([
                Permission::firstOrCreate(['name' => 'manage users', 'guard_name' => 'api']),
                Permission::firstOrCreate(['name' => 'users:create', 'guard_name' => 'api']),
                Permission::firstOrCreate(['name' => 'users:view', 'guard_name' => 'api']),
                Permission::firstOrCreate(['name' => 'users:edit', 'guard_name' => 'api']),
                Permission::firstOrCreate(['name' => 'company:view', 'guard_name' => 'api']),
            ]);

            $issued = $managementUser->createToken('auth_token');
            $issued->token->forceFill(['tenant_id' => $this->tenant->id])->save();
            $this->token = $issued->accessToken;

            Company::create([
                'name' => 'Test Co',
                'date_type' => 'AD',
                'is_active' => true,
            ]);

            app(CompanyDatabaseManager::class)->provision(self::COMPANY_ID, self::TENANT_ID, 'Test Co');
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
        // Restore the global tenancy template so this test's MySQL wiring does
        // not leak into the sqlite suite (RefreshDatabase uses the default
        // connection; a stale template_tenant_connection corrupts later runs).
        Config::set('tenancy.database.template_tenant_connection', null);
        unset(config('database.connections')['mysql_server']);

        parent::tearDown();
    }

    private function serverConfig(): array
    {
        // database=null → server-level connection (phpunit.xml forces
        // DB_DATABASE=:memory:, which is not a real MySQL schema).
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

    private function createEmployee(array $payload, int $companyId = self::COMPANY_ID)
    {
        tenancy()->initialize($this->tenant);
        try {
            return $this->withHeader('X-Tenant-ID', self::TENANT_ID)
                ->withToken($this->token)
                ->postJson('/api/tenant/companies/'.$companyId.'/users', $payload);
        } finally {
            tenancy()->end();
        }
    }

    public function test_company_user_lifecycle(): void
    {
        // Happy path — employee lands in the COMPANY database.
        $this->createEmployee([
            'name' => 'Emp One',
            'username' => 'emp1',
            'email' => 'emp1@company.test',
            'password' => 'password123',
        ])
            ->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.username', 'emp1')
            ->assertJsonPath('data.company_id', self::COMPANY_ID);

        tenancy()->initialize($this->tenant);
        app(CompanyDatabaseManager::class)->setCompanyConnection(self::COMPANY_ID, self::TENANT_ID);
        $row = DB::connection('company')->table('users')->where('username', 'emp1')->first();
        tenancy()->end();
        $this->assertNotNull($row, 'employee row must exist in the company database');

        // Duplicate username inside the same company → 422.
        $this->createEmployee([
            'name' => 'Emp Dup',
            'username' => 'emp1',
            'password' => 'password123',
        ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        // Unprovisioned company → 409.
        tenancy()->initialize($this->tenant);
        Company::create(['name' => 'Ghost Co', 'date_type' => 'AD']);
        $ghostId = (int) Company::query()->where('name', 'Ghost Co')->value('id');
        tenancy()->end();

        $this->createEmployee([
            'name' => 'Emp Three',
            'username' => 'emp3',
            'password' => 'password123',
        ], $ghostId)
            ->assertStatus(409)
            ->assertJsonPath('success', false);
    }

    public function test_index_lists_company_users(): void
    {
        $this->createEmployee([
            'name' => 'Emp List',
            'username' => 'emplist',
            'password' => 'password123',
        ])->assertStatus(201);

        $response = $this->createEmployee([
            'name' => 'Emp Two',
            'username' => 'emp2',
            'password' => 'password123',
        ])->assertStatus(201);

        tenancy()->initialize($this->tenant);
        try {
            $response = $this->withHeader('X-Tenant-ID', self::TENANT_ID)
                ->withToken($this->token)
                ->getJson('/api/tenant/companies/'.self::COMPANY_ID.'/users');
        } finally {
            tenancy()->end();
        }

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data')
            ->assertJsonStructure([
                'data' => [[
                    'id', 'name', 'username', 'email', 'is_active',
                    'can_manage_all_branches', 'branch_ids', 'branches',
                ]],
            ]);

        $usernames = collect($response->json('data'))->pluck('username')->all();
        $this->assertContains('emp2', $usernames);
        $this->assertContains('emplist', $usernames);
    }

    public function test_update_company_user(): void
    {
        $this->createEmployee([
            'name' => 'Emp Update',
            'username' => 'empupdate',
            'password' => 'password123',
        ])->assertStatus(201);

        tenancy()->initialize($this->tenant);
        try {
            $userId = (int) DB::connection('company')->table('users')
                ->where('username', 'empupdate')->value('id');
        } finally {
            tenancy()->end();
        }

        tenancy()->initialize($this->tenant);
        try {
            $response = $this->withHeader('X-Tenant-ID', self::TENANT_ID)
                ->withToken($this->token)
                ->putJson('/api/tenant/companies/'.self::COMPANY_ID.'/users/'.$userId, [
                    'name' => 'Emp Updated Name',
                    'is_active' => false,
                    'can_manage_all_branches' => true,
                    'password' => 'newpassword123',
                ]);
        } finally {
            tenancy()->end();
        }

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'Emp Updated Name')
            ->assertJsonPath('data.is_active', false)
            ->assertJsonPath('data.can_manage_all_branches', true);

        tenancy()->initialize($this->tenant);
        app(CompanyDatabaseManager::class)->setCompanyConnection(self::COMPANY_ID, self::TENANT_ID);
        $row = DB::connection('company')->table('users')->where('id', $userId)->first();
        tenancy()->end();

        $this->assertNotNull($row);
        $this->assertSame('Emp Updated Name', $row->name);
        // Password updated (single hash via the `hashed` cast — verifiable).
        $this->assertTrue(Hash::check('newpassword123', $row->password));
    }

    public function test_company_user_email_must_be_unique(): void
    {
        $this->createEmployee([
            'name' => 'Emp A',
            'username' => 'empa',
            'email' => 'shared@company.test',
            'password' => 'password123',
        ])->assertStatus(201);

        // Different username, same email → 422 on create.
        $this->createEmployee([
            'name' => 'Emp B',
            'username' => 'empb',
            'email' => 'shared@company.test',
            'password' => 'password123',
        ])->assertStatus(422)->assertJsonPath('success', false);

        $this->createEmployee([
            'name' => 'Emp C',
            'username' => 'empc',
            'email' => 'empc@company.test',
            'password' => 'password123',
        ])->assertStatus(201);

        tenancy()->initialize($this->tenant);
        try {
            $empcId = (int) DB::connection('company')->table('users')
                ->where('username', 'empc')->value('id');

            $response = $this->withHeader('X-Tenant-ID', self::TENANT_ID)
                ->withToken($this->token)
                ->putJson('/api/tenant/companies/'.self::COMPANY_ID.'/users/'.$empcId, [
                    'email' => 'shared@company.test',
                ]);
        } finally {
            tenancy()->end();
        }

        // Update to an email already used in the company → 422 (not a DB 500).
        $response->assertStatus(422)->assertJsonPath('success', false);
    }
}
