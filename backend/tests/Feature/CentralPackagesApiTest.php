<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Package;
use App\Models\PackageFeature;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Tests\TenantTestCase;

/**
 * Central package + package-feature CRUD (Stage 1 coverage).
 */
class CentralPackagesApiTest extends TenantTestCase
{
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $centralAdmin = User::create([
            'name' => 'Central Admin',
            'email' => 'central-pkg-'.uniqid().'@example.com',
            'password' => bcrypt('secret123'),
            'is_active' => true,
        ]);

        foreach (['packages:view', 'packages:manage'] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'api']);
        }
        $centralAdmin->givePermissionTo(['packages:view', 'packages:manage']);

        $token = $centralAdmin->createToken('auth_token');
        $token->token->forceFill(['tenant_id' => null])->save();
        $this->token = $token->accessToken;
    }

    public function test_package_crud(): void
    {
        $create = $this->withToken($this->token)->postJson('/api/central/packages', [
            'name' => 'starter',
            'display_name' => 'Starter',
            'price' => 499,
            'billing_cycle' => 'monthly',
        ]);

        $create->assertStatus(201);
        $id = $create->json('data.id');
        $this->assertNotNull($id);

        $this->withToken($this->token)
            ->getJson('/api/central/packages')
            ->assertStatus(200);

        $this->withToken($this->token)
            ->putJson("/api/central/packages/{$id}", [
                'display_name' => 'Starter Plus',
                'price' => 599,
                'billing_cycle' => 'monthly',
            ])
            ->assertStatus(200);

        $this->assertSame('Starter Plus', Package::findOrFail($id)->display_name);

        $this->withToken($this->token)
            ->deleteJson("/api/central/packages/{$id}")
            ->assertStatus(200);
    }

    public function test_package_features_sync_to_pivot_and_drive_has_feature(): void
    {
        $feature = PackageFeature::create([
            'code' => 'inventory:enabled',
            'name' => 'Inventory',
            'is_active' => true,
        ]);

        $create = $this->withToken($this->token)->postJson('/api/central/packages', [
            'name' => 'featured',
            'display_name' => 'Featured',
            'price' => 100,
            'billing_cycle' => 'monthly',
            'feature_ids' => [$feature->id],
            'feature_limits' => [(string) $feature->id => ['max_items' => 250]],
        ]);

        $create->assertStatus(201);
        $package = Package::findOrFail($create->json('data.id'));

        // hasFeature() reads the pivot, not the JSON column.
        $this->assertTrue($package->hasFeature('inventory:enabled'));
        $this->assertSame(250, $package->getFeatureLimit('inventory:enabled', 'max_items'));
        $this->assertSame(['inventory:enabled'], $package->features);
    }

    public function test_core_features_are_available_to_every_package(): void
    {
        PackageFeature::create([
            'code' => 'core:shared',
            'name' => 'Shared Core',
            'is_core' => true,
            'is_active' => true,
        ]);

        $package = Package::create([
            'name' => 'core-'.uniqid(),
            'display_name' => 'Core',
            'price' => 0,
            'billing_cycle' => 'monthly',
        ]);

        $this->assertTrue($package->hasFeature('core:shared'));
    }

    public function test_destroy_rejects_core_features(): void
    {
        $feature = PackageFeature::create([
            'code' => 'core:protected',
            'name' => 'Protected',
            'is_core' => true,
            'is_active' => true,
        ]);

        $this->withToken($this->token)
            ->deleteJson("/api/central/package-features/{$feature->id}")
            ->assertStatus(422);

        $this->assertDatabaseHas('package_features', ['id' => $feature->id]);
    }

    public function test_category_must_be_a_known_key(): void
    {
        $this->withToken($this->token)
            ->postJson('/api/central/package-features', [
                'code' => 'bad:category',
                'name' => 'Bad Category',
                'category' => 'not-a-category',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('category');
    }

    public function test_package_routes_require_permission(): void
    {
        $noPerm = User::create([
            'name' => 'No Perm',
            'email' => 'noperm-pkg-'.uniqid().'@example.com',
            'password' => bcrypt('secret123'),
            'is_active' => true,
        ]);
        $token = $noPerm->createToken('auth_token');
        $token->token->forceFill(['tenant_id' => null])->save();

        $this->withToken($token->accessToken)
            ->getJson('/api/central/packages')
            ->assertStatus(403);
    }

    public function test_package_feature_create_and_list(): void
    {
        $this->withToken($this->token)
            ->postJson('/api/central/package-features', [
                'code' => 'advanced-reporting',
                'name' => 'Advanced Reporting',
            ])
            ->assertStatus(201);

        $this->assertTrue(
            PackageFeature::query()->where('code', 'advanced-reporting')->exists()
        );

        $this->withToken($this->token)
            ->getJson('/api/central/package-features')
            ->assertStatus(200);
    }
}
