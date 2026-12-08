<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Requests\StoreCompanyRequest;
use App\Http\Resources\CompanyResource;
use App\Models\Company;
use Database\Seeders\CompanyCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Spatie\Permission\Models\Permission;
use Tests\TenantTestCase;

/**
 * Company-type (`category`) selection: the create/update rules accept only
 * known, active category keys, and the tenant-facing categories endpoint
 * returns the catalog the create form populates from.
 */
class CompanyCategorySelectionTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withinTenant(fn () => $this->seed(CompanyCategorySeeder::class));
    }

    public function test_store_rules_accept_a_known_active_category(): void
    {
        $this->withinTenant(function (): void {
            $rules = (new StoreCompanyRequest)->rules();
            $categoryRules = $rules['category'];

            $this->assertTrue(
                Validator::make(['category' => 'school'], ['category' => $categoryRules])->passes(),
            );
            $this->assertTrue(
                Validator::make(['category' => null], ['category' => $categoryRules])->passes(),
                'category is optional',
            );
        });
    }

    public function test_store_rules_reject_an_unknown_category(): void
    {
        $this->withinTenant(function (): void {
            $rules = (new StoreCompanyRequest)->rules();

            $this->assertFalse(
                Validator::make(['category' => 'not_a_real_category'], ['category' => $rules['category']])->passes(),
            );
        });
    }

    public function test_company_type_is_locked_once_set(): void
    {
        // UpdateCompanyRequest::authorize() gates on the Super Admin roles or
        // the legacy `companies:manage` permission — grant it like the
        // CompanyUpdateTest does.
        $this->withinTenant(function (): void {
            Permission::firstOrCreate(['name' => 'companies:manage', 'guard_name' => 'api']);
            $this->managementUser->givePermissionTo('companies:manage');
        });

        // A company that has no type yet can still be given one.
        $this->actingAsManagementUser()
            ->putJson('/api/tenant/companies/'.$this->company->id, ['category' => 'school'])
            ->assertOk()
            ->assertJsonPath('data.category', 'school');

        // Once set, a different value is rejected.
        $this->actingAsManagementUser()
            ->putJson('/api/tenant/companies/'.$this->company->id, ['category' => 'hospital'])
            ->assertStatus(422)
            ->assertJsonPath('errors.category.0', 'The company type cannot be changed once it has been set.');

        // Clearing it is a change too, and is rejected.
        $this->actingAsManagementUser()
            ->putJson('/api/tenant/companies/'.$this->company->id, ['category' => null])
            ->assertStatus(422)
            ->assertJsonPath('errors.category.0', 'The company type cannot be changed once it has been set.');

        // Re-sending the same value (e.g. a full edit form) is allowed and the
        // other fields still update.
        $this->actingAsManagementUser()
            ->putJson('/api/tenant/companies/'.$this->company->id, ['category' => 'school', 'city' => 'Kathmandu'])
            ->assertOk()
            ->assertJsonPath('data.category', 'school')
            ->assertJsonPath('data.city', 'Kathmandu');

        $this->withinTenant(function (): void {
            $this->assertSame('school', $this->company->fresh()->category);
        });
    }

    public function test_categories_endpoint_lists_active_categories(): void
    {
        $response = $this->actingAsManagementUser()->getJson('/api/tenant/companies/categories');

        $response->assertOk();
        $keys = array_column($response->json('data'), 'key');

        $this->assertContains('school', $keys);
        $this->assertContains('hospital', $keys);
    }

    public function test_company_resource_exposes_category(): void
    {
        $this->withinTenant(function (): void {
            $company = Company::create([
                'name' => 'Typed Co',
                'date_type' => 'AD',
                'category' => 'retail',
            ]);

            $this->assertSame('retail', $company->fresh()->category);

            $payload = (new CompanyResource($company))->resolve();
            $this->assertArrayHasKey('category', $payload);
            $this->assertSame('retail', $payload['category']);
        });
    }
}
