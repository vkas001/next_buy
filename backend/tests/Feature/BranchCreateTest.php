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
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Branch creation against a REAL MySQL tenant + company database.
 *
 * Company migrations use MySQL-only DDL, so the company database cannot be
 * provisioned on the shared sqlite test connection (mirrors
 * CompanyUserCreationTest). All scenarios run sequentially inside one test so
 * the expensive tenant + company provisioning happens once.
 *
 * @group mysql  — real-MySQL provisioning conflicts with the shared sqlite
 *                 RefreshDatabase state; run with `php artisan test --group=mysql`.
 */
class BranchCreateTest extends TestCase
{
    use RefreshDatabase;

    private const SERVER_CONN = 'mysql_server_branch';

    private const TENANT_ID = 'branch_tenant';

    private const TENANT_DB = 'ibiz_branch_tenant';

    private const COMPANY_ID = 1;

    protected string $token;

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
            'name' => 'Branch Test Tenant',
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
                'can_manage_all_companies' => true,
            ]);
            $managementUser->givePermissionTo([
                Permission::firstOrCreate(['name' => 'branch:view', 'guard_name' => 'api']),
                Permission::firstOrCreate(['name' => 'branch:create', 'guard_name' => 'api']),
                Permission::firstOrCreate(['name' => 'branch:edit', 'guard_name' => 'api']),
            ]);

            $issued = $managementUser->createToken('auth_token');
            $issued->token->forceFill(['tenant_id' => $this->tenant->id])->save();
            $this->token = $issued->accessToken;

            Company::create([
                'name' => 'Branch Co',
                'date_type' => 'AD',
            ]);

            app(CompanyDatabaseManager::class)->provision(self::COMPANY_ID, self::TENANT_ID, 'Branch Co');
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

    private function storeBranch(array $payload): TestResponse
    {
        return $this->withHeader('X-Tenant-ID', self::TENANT_ID)
            ->withToken($this->token)
            ->postJson('/api/tenant/branches', $payload);
    }

    private function updateBranch(int $id, array $payload): TestResponse
    {
        return $this->withHeader('X-Tenant-ID', self::TENANT_ID)
            ->withToken($this->token)
            ->putJson('/api/tenant/branches/'.$id, $payload);
    }

    public function test_branch_creation_flows(): void
    {
        // Fresh name in the company → 201.
        $headOffice = $this->storeBranch([
            'name' => 'Head Office',
            'code' => 'MAIN',
            'company_id' => self::COMPANY_ID,
        ]);

        $headOffice->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'Head Office')
            // Branches are company-scoped: the resource reports the active
            // company context, not a (non-existent) company_id column.
            ->assertJsonPath('data.company_id', self::COMPANY_ID);
        $headOfficeId = $headOffice->json('data.id');

        // Exact duplicate name → 422 with a friendly, SQLSTATE-free message.
        $duplicate = $this->storeBranch([
            'name' => 'Head Office',
            'company_id' => self::COMPANY_ID,
        ]);

        $duplicate->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['name']])
            ->assertJsonPath('errors.name.0', 'A branch with this name already exists.');
        $this->assertStringNotContainsString('SQLSTATE', $duplicate->json('message'));

        // Case-variant duplicate is caught too (matches the case-insensitive
        // unique index and the mobile pre-check).
        $this->storeBranch([
            'name' => 'hEAD oFFICE',
            'company_id' => self::COMPANY_ID,
        ])
            ->assertStatus(422)
            ->assertJsonPath('errors.name.0', 'A branch with this name already exists.');

        // A different name in the same company still succeeds.
        $this->storeBranch([
            'name' => 'Warehouse',
            'company_id' => self::COMPANY_ID,
        ])
            ->assertStatus(201)
            ->assertJsonPath('data.name', 'Warehouse');

        // ── Update path (PUT /tenant/branches/{id}) ──────────────────────
        // The route param is a bare id string; the edit-save used to crash on
        // "Attempt to read property \"id\" on string" (ruled out by reading
        // `->id` off the string route param). Self-name update stays 200.
        $this->updateBranch($headOfficeId, ['name' => 'Head Office', 'company_id' => self::COMPANY_ID])
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'Head Office');

        // Renaming onto another branch's existing name → friendly 422.
        $this->updateBranch($headOfficeId, ['name' => 'Warehouse', 'company_id' => self::COMPANY_ID])
            ->assertStatus(422)
            ->assertJsonPath('errors.name.0', 'A branch with this name already exists.');

        // A fresh rename succeeds.
        $this->updateBranch($headOfficeId, ['name' => 'Head Office Renamed', 'company_id' => self::COMPANY_ID])
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'Head Office Renamed');

        // Rename back so the final row assertions below stay valid.
        $this->updateBranch($headOfficeId, ['name' => 'Head Office', 'company_id' => self::COMPANY_ID])
            ->assertStatus(200);

        // The created rows live in the COMPANY database, not the tenant DB.
        tenancy()->initialize($this->tenant);
        app(CompanyDatabaseManager::class)->setCompanyConnection(self::COMPANY_ID, self::TENANT_ID);
        $names = DB::connection('company')->table('branches')->pluck('name');
        tenancy()->end();

        $this->assertContains('Head Office', $names);
        $this->assertContains('Warehouse', $names);
        $this->assertCount(2, $names);
    }
}
