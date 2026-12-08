<?php

namespace Tests\Feature;

use App\Http\Controllers\Tenant\Company\CompanyContextController;
use App\Models\AppModule;
use App\Models\ModuleCategory;
use App\Models\Tenant\CompanyCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class CompanyCategoryContextTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // System modules: one universal, one restricted to retail only.
        AppModule::create([
            'key' => 'tenant-sales-vouchers',
            'module_key' => 'sales',
            'display_name' => 'Sales Vouchers',
            'component_name' => 'TenantSalesVouchers',
            'realms' => ['company'],
            'is_system' => true,
            'is_active' => true,
            'version' => '1.0.0',
        ]);

        $restricted = AppModule::create([
            'key' => 'tenant-inventory-items',
            'module_key' => 'inventory',
            'display_name' => 'Items',
            'component_name' => 'TenantInventoryItems',
            'realms' => ['company'],
            'is_system' => true,
            'is_active' => true,
            'version' => '1.0.0',
        ]);

        ModuleCategory::create([
            'app_module_id' => $restricted->id,
            'category_key' => 'retail',
            'default_in_category' => true,
        ]);

        // company_categories lives in the tenant DB.
        $this->withinTenant(function (): void {
            CompanyCategory::query()->where('key', 'retail')->delete();
            CompanyCategory::create([
                'key' => 'retail',
                'display_name' => 'Retail',
                'vocabulary' => ['party:customer' => 'Customer'],
                'is_active' => true,
            ]);
        });
    }

    /** Invoke the context controller with the active company set to the given category. */
    protected function invokeContext(?string $category): array
    {
        return $this->withinTenant(function () use ($category): array {
            $this->company->update(['category' => $category]);
            config(['tenant.company_id' => $this->company->id]);

            $response = app(CompanyContextController::class)(request());

            return $response->getData(true);
        });
    }

    public function test_restricted_module_is_omitted_when_company_category_mismatches(): void
    {
        $data = $this->invokeContext('hospital');
        $keys = array_column($data['modules'], 'key');

        // Universal module present; restricted-to-retail module omitted.
        $this->assertContains('tenant-sales-vouchers', $keys);
        $this->assertNotContains('tenant-inventory-items', $keys);
    }

    public function test_restricted_module_included_when_company_category_matches(): void
    {
        $data = $this->invokeContext('retail');
        $keys = array_column($data['modules'], 'key');

        $this->assertContains('tenant-sales-vouchers', $keys);
        $this->assertContains('tenant-inventory-items', $keys);
    }

    public function test_vocabulary_reflects_the_company_category(): void
    {
        $data = $this->invokeContext('retail');

        $this->assertSame('retail', $data['company']['category']);
        $this->assertSame('Customer', $data['vocabulary']['party:customer']);
        $this->assertSame('Customer', $data['defaults']['party_type']);
    }

    public function test_company_without_category_keeps_universal_modules_only(): void
    {
        $data = $this->invokeContext(null);
        $keys = array_column($data['modules'], 'key');

        $this->assertContains('tenant-sales-vouchers', $keys);
        $this->assertNotContains('tenant-inventory-items', $keys);
    }
}
