<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\CompanyType;
use App\Models\User;
use Database\Seeders\AppModuleSeeder;
use Database\Seeders\CompanyTypeSeeder;
use Database\Seeders\ModuleCategorySeeder;
use Spatie\Permission\Models\Permission;
use Tests\TenantTestCase;

/**
 * Central canonical company types + module bundle governance.
 */
class CentralCompanyTypeApiTest extends TenantTestCase
{
    private string $centralToken;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAsCentralAdmin();
        $this->seed(CompanyTypeSeeder::class);
    }

    private function actingAsCentralAdmin(): void
    {
        $centralAdmin = User::create([
            'name' => 'Central Admin',
            'email' => 'central-ct-'.uniqid().'@example.com',
            'password' => bcrypt('secret123'),
            'is_active' => true,
        ]);

        foreach (['company_types:view', 'company_types:manage'] as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'api']);
        }
        $centralAdmin->givePermissionTo(['company_types:view', 'company_types:manage']);

        $token = $centralAdmin->createToken('auth_token');
        $token->token->forceFill(['tenant_id' => null])->save();
        $this->centralToken = $token->accessToken;
    }

    public function test_lists_seeded_company_types(): void
    {
        $response = $this->withToken($this->centralToken)
            ->getJson('/api/central/company-types');

        $response->assertStatus(200)
            ->assertJsonPath('success', true);

        $keys = collect($response->json('data'))->pluck('key')->all();
        $this->assertContains('school', $keys);
        $this->assertContains('hospital', $keys);
    }

    public function test_creates_and_updates_a_company_type(): void
    {
        $this->withToken($this->centralToken)
            ->postJson('/api/central/company-types', [
                'key' => 'cooperative',
                'display_name' => 'Cooperative',
                'description' => 'Member-owned businesses',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.key', 'cooperative');

        $this->withToken($this->centralToken)
            ->putJson('/api/central/company-types/cooperative', [
                'key' => 'cooperative',
                'display_name' => 'Cooperative Society',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.display_name', 'Cooperative Society');
    }

    public function test_bumping_the_bundle_version(): void
    {
        $before = CompanyType::query()->where('key', 'school')->value('bundle_version');

        $this->withToken($this->centralToken)
            ->postJson('/api/central/company-types/school/bundle/bump')
            ->assertStatus(200)
            ->assertJsonPath('bundle_version', $before + 1);
    }

    public function test_applying_the_bundle_installs_default_modules_for_existing_companies(): void
    {
        $this->seed(AppModuleSeeder::class);
        $this->seed(ModuleCategorySeeder::class);

        $this->withinTenant(function (): void {
            $this->company->forceFill(['category' => 'school'])->save();
        });

        $response = $this->withToken($this->centralToken)
            ->postJson('/api/central/company-types/school/apply');

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.type', 'school');

        $this->assertGreaterThanOrEqual(1, $response->json('data.installs'));
    }

    public function test_view_permission_is_required(): void
    {
        $user = User::create([
            'name' => 'No Perm',
            'email' => 'noperm-ct-'.uniqid().'@example.com',
            'password' => bcrypt('secret123'),
            'is_active' => true,
        ]);
        $token = $user->createToken('auth_token');
        $token->token->forceFill(['tenant_id' => null])->save();

        $this->withToken($token->accessToken)
            ->getJson('/api/central/company-types')
            ->assertStatus(403);
    }
}
