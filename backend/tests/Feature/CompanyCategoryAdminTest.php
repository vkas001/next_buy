<?php

namespace Tests\Feature;

use App\Models\AppModule;
use App\Models\Company;
use App\Models\ModuleCategory;
use App\Models\Tenant\CompanyCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class CompanyCategoryAdminTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->salesModule = AppModule::create([
            'key' => 'tenant-sales-vouchers',
            'module_key' => 'sales',
            'display_name' => 'Sales Vouchers',
            'component_name' => 'TenantSalesVouchers',
            'realms' => ['company'],
            'is_system' => true,
            'is_active' => true,
            'version' => '1.0.0',
        ]);
    }

    protected function centralToken(): string
    {
        $admin = User::create([
            'name' => 'Central Admin',
            'email' => 'category-admin-'.uniqid().'@example.com',
            'password' => bcrypt('secret123'),
            'is_active' => true,
        ]);
        $token = $admin->createToken('auth_token');
        $token->token->forceFill(['tenant_id' => null])->save();

        return $token->accessToken;
    }

    public function test_list_returns_tenant_categories(): void
    {
        $this->withinTenant(function () {
            CompanyCategory::create([
                'key' => 'clinic',
                'display_name' => 'Clinic',
                'description' => 'Small medical clinics',
                'vocabulary' => ['party:customer' => 'Patient'],
                'is_active' => true,
            ]);
        });

        $response = $this->withToken($this->centralToken())
            ->getJson("/api/central/tenants/{$this->tenant->id}/company-categories")
            ->assertOk();

        $clinic = collect($response->json('data'))->firstWhere('key', 'clinic');
        $this->assertSame('Clinic', $clinic['display_name']);
        $this->assertSame('Patient', $clinic['vocabulary']['party:customer']);
    }

    public function test_store_creates_category(): void
    {
        $this->withToken($this->centralToken())
            ->postJson("/api/central/tenants/{$this->tenant->id}/company-categories", [
                'key' => 'clinic',
                'display_name' => 'Clinic',
                'description' => 'Small medical clinics',
                'vocabulary' => ['party:customer' => 'Patient'],
                'is_active' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('data.key', 'clinic');

        $this->withinTenant(function () {
            $this->assertTrue(
                CompanyCategory::query()->where('key', 'clinic')->exists()
            );
        });
    }

    public function test_store_rejects_duplicate_key(): void
    {
        $this->withinTenant(function () {
            CompanyCategory::create([
                'key' => 'clinic',
                'display_name' => 'Clinic',
                'vocabulary' => null,
                'is_active' => true,
            ]);
        });

        $this->withToken($this->centralToken())
            ->postJson("/api/central/tenants/{$this->tenant->id}/company-categories", [
                'key' => 'clinic',
                'display_name' => 'Clinic Again',
            ])
            ->assertStatus(422);
    }

    public function test_update_changes_display_name(): void
    {
        $this->withinTenant(function () {
            CompanyCategory::create([
                'key' => 'clinic',
                'display_name' => 'Clinic',
                'vocabulary' => null,
                'is_active' => true,
            ]);
        });

        $this->withToken($this->centralToken())
            ->putJson("/api/central/tenants/{$this->tenant->id}/company-categories/clinic", [
                'key' => 'clinic',
                'display_name' => 'Medical Clinic',
                'vocabulary' => ['party:customer' => 'Patient'],
            ])
            ->assertOk();

        $this->withinTenant(function () {
            $this->assertSame(
                'Medical Clinic',
                CompanyCategory::query()->where('key', 'clinic')->value('display_name')
            );
        });
    }

    public function test_delete_refuses_when_category_in_use(): void
    {
        $this->withinTenant(function () {
            CompanyCategory::create([
                'key' => 'clinic',
                'display_name' => 'Clinic',
                'vocabulary' => null,
                'is_active' => true,
            ]);

            Company::create([
                'name' => 'Clinic One',
                'category' => 'clinic',
                'is_active' => true,
            ]);
        });

        $this->withToken($this->centralToken())
            ->deleteJson("/api/central/tenants/{$this->tenant->id}/company-categories/clinic")
            ->assertStatus(422);

        $this->withinTenant(function () {
            $this->assertTrue(CompanyCategory::query()->where('key', 'clinic')->exists());
        });
    }

    public function test_delete_removes_unused_category(): void
    {
        $this->withinTenant(function () {
            CompanyCategory::create([
                'key' => 'clinic',
                'display_name' => 'Clinic',
                'vocabulary' => null,
                'is_active' => true,
            ]);
        });

        $this->withToken($this->centralToken())
            ->deleteJson("/api/central/tenants/{$this->tenant->id}/company-categories/clinic")
            ->assertOk();

        $this->withinTenant(function () {
            $this->assertFalse(CompanyCategory::query()->where('key', 'clinic')->exists());
        });
    }

    public function test_module_category_assignments_sync_replaces_rows(): void
    {
        ModuleCategory::create([
            'app_module_id' => $this->salesModule->id,
            'category_key' => 'retail',
            'default_in_category' => true,
        ]);

        $this->withToken($this->centralToken())
            ->putJson("/api/central/app-modules/{$this->salesModule->id}/categories", [
                'categories' => [
                    ['category_key' => 'hospital', 'default_in_category' => true],
                    ['category_key' => 'consultancy', 'default_in_category' => false],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $keys = ModuleCategory::query()
            ->where('app_module_id', $this->salesModule->id)
            ->orderBy('category_key')
            ->pluck('category_key')
            ->all();

        $this->assertSame(['consultancy', 'hospital'], $keys);
    }

    public function test_module_category_assignments_list(): void
    {
        ModuleCategory::create([
            'app_module_id' => $this->salesModule->id,
            'category_key' => 'retail',
            'default_in_category' => true,
        ]);

        $response = $this->withToken($this->centralToken())
            ->getJson("/api/central/app-modules/{$this->salesModule->id}/categories")
            ->assertOk();

        $this->assertSame('retail', $response->json('data.0.category_key'));
    }
}
