<?php

declare(strict_types=1);

namespace Tests\Feature\Tax;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TenantTestCase;

/**
 * Company-tier tax CRUD API.
 *
 * Exercises the routes registered by the tax module under api/company/tax:
 * tax rate changes (create/view only), local taxes (full CRUD) and tax return
 * periods (full CRUD). A real sqlite company database is provisioned so the
 * CompanyScoped models and the model-based validation rules resolve against
 * the active company connection.
 */
class TaxModuleApiTest extends TenantTestCase
{
    use InteractsWithTaxCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installTaxModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_tax_routes_are_registered_under_the_module_prefix(): void
    {
        $expected = [
            'tax-rate-changes.index',
            'tax-rate-changes.show',
            'tax-rate-changes.store',
            'local-taxes.index',
            'local-taxes.show',
            'local-taxes.store',
            'local-taxes.update',
            'local-taxes.destroy',
            'tax-return-periods.index',
            'tax-return-periods.show',
            'tax-return-periods.store',
            'tax-return-periods.update',
            'tax-return-periods.destroy',
        ];

        foreach ($expected as $name) {
            $this->assertTrue(
                Route::getRoutes()->hasNamedRoute($name),
                "Expected route [{$name}] to be registered."
            );
        }

        $store = Route::getRoutes()->getByName('tax-rate-changes.store');

        $this->assertNotNull($store);
        $this->assertSame('api/company/tax/tax-rate-changes', $store->uri());
        $this->assertContains('module.enabled:tax', $store->gatherMiddleware());
        $this->assertContains('ensure.token.tenant.matches', $store->gatherMiddleware());
        $this->assertContains('throttle:tenant-api', $store->gatherMiddleware());
        $this->assertContains('permission:tax_rate_change:create', $store->gatherMiddleware());

        // tax_rate_change grants create/view only — no update/delete surface.
        $this->assertFalse(Route::getRoutes()->hasNamedRoute('tax-rate-changes.update'));
        $this->assertFalse(Route::getRoutes()->hasNamedRoute('tax-rate-changes.destroy'));

        $edit = Route::getRoutes()->getByName('local-taxes.update');

        $this->assertNotNull($edit);
        $this->assertContains('permission:local_tax:edit', $edit->gatherMiddleware());
    }

    public function test_tax_rate_changes_can_be_listed_and_filtered_by_category(): void
    {
        $goods = $this->createTaxCategory('Goods 13%');
        $services = $this->createTaxCategory('Services 13%');

        $this->createTaxRateChange($goods);
        $this->createTaxRateChange($services);

        $response = $this->authCompany()
            ->getJson('/api/company/tax/tax-rate-changes?tax_category_id='.$goods);

        $response->assertOk();
        $this->assertCount(1, $response->json('data'));
        $this->assertSame($goods, $response->json('data.0.tax_category_id'));
        $this->assertSame('2026-01-01', $response->json('data.0.effective_date'));
    }

    public function test_local_tax_can_be_created_updated_and_is_unique_per_branch(): void
    {
        $branchId = $this->createBranch('Main Branch');

        $create = $this->authCompany()->postJson('/api/company/tax/local-taxes', [
            'branch_id' => $branchId,
            'local_city' => 'Kathmandu',
            'default_type' => 'goods',
            'rate_import_export' => 1.5,
            'entry_tax' => 0,
            'service_tax' => 0,
            'is_active' => true,
        ]);

        $create->assertCreated();
        $create->assertJsonPath('data.local_city', 'Kathmandu');
        $id = $create->json('data.id');

        // Duplicate city in the same branch is rejected.
        $this->authCompany()->postJson('/api/company/tax/local-taxes', [
            'branch_id' => $branchId,
            'local_city' => 'Kathmandu',
        ])->assertStatus(422)->assertJsonValidationErrors('local_city');

        // The same city in a different branch is allowed.
        $otherBranch = $this->createBranch('Second Branch');
        $this->authCompany()->postJson('/api/company/tax/local-taxes', [
            'branch_id' => $otherBranch,
            'local_city' => 'Kathmandu',
        ])->assertCreated();

        $this->authCompany()->putJson('/api/company/tax/local-taxes/'.$id, [
            'branch_id' => $branchId,
            'local_city' => 'Kathmandu',
            'is_active' => false,
        ])->assertOk()->assertJsonPath('data.is_active', false);
    }

    public function test_tax_return_period_can_be_created_and_filed(): void
    {
        $fiscalYearId = $this->createFiscalYear();

        $create = $this->authCompany()->postJson('/api/company/tax/tax-return-periods', [
            'fiscal_year_id' => $fiscalYearId,
            'period_name' => 'Shrawan 2082',
            'period_type' => 'monthly',
            'start_date_en' => '2025-07-17',
            'end_date_en' => '2025-08-16',
            'start_date_np' => '2082-04-01',
            'end_date_np' => '2082-04-31',
            'return_type' => 'vat',
            'status' => 'open',
        ]);

        $create->assertCreated();
        $create->assertJsonPath('data.status', 'open');
        $id = $create->json('data.id');

        $this->authCompany()->putJson('/api/company/tax/tax-return-periods/'.$id, [
            'fiscal_year_id' => $fiscalYearId,
            'period_name' => 'Shrawan 2082',
            'period_type' => 'monthly',
            'start_date_en' => '2025-07-17',
            'end_date_en' => '2025-08-16',
            'return_type' => 'vat',
            'status' => 'filed',
            'remarks' => 'Filed via IRD portal',
        ])->assertOk()->assertJsonPath('data.status', 'filed');

        $this->authCompany()->getJson('/api/company/tax/tax-return-periods/'.$id)
            ->assertOk()
            ->assertJsonPath('data.id', $id);
    }

    public function test_tax_endpoints_reject_invalid_foreign_keys_and_dates(): void
    {
        $this->authCompany()->postJson('/api/company/tax/tax-rate-changes', [
            'tax_category_id' => 999999,
            'effective_date' => '2026-01-01',
        ])->assertStatus(422)->assertJsonValidationErrors('tax_category_id');

        $fiscalYearId = $this->createFiscalYear();

        $this->authCompany()->postJson('/api/company/tax/tax-return-periods', [
            'fiscal_year_id' => $fiscalYearId,
            'period_name' => 'Bad Period',
            'period_type' => 'monthly',
            'start_date_en' => '2026-02-01',
            'end_date_en' => '2026-01-01',
            'return_type' => 'vat',
        ])->assertStatus(422)->assertJsonValidationErrors('end_date_en');
    }

    private function createTaxRateChange(int $taxCategoryId): void
    {
        $this->authCompany()->postJson('/api/company/tax/tax-rate-changes', [
            'tax_category_id' => $taxCategoryId,
            'effective_date' => '2026-01-01',
            'rate_local' => 13,
            'rate_imp_exp' => 13,
            'is_active' => true,
        ])->assertCreated();
    }

    private function createTaxCategory(string $name): int
    {
        return (int) DB::connection('company')->table('tax_categories')->insertGetId([
            'name' => $name,
            'type' => 'goods',
            'rate_local' => 13,
            'rate_imp_exp' => 13,
            'tax_on_mrp' => false,
            'mrp_tax_rate' => 0,
            'tax_on_mrp_type' => 'exclusive',
            'service_tax_rate' => 0,
            'is_active' => true,
            'is_default' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createBranch(string $name): int
    {
        return (int) DB::connection('company')->table('branches')->insertGetId([
            'name' => $name,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createFiscalYear(): int
    {
        return (int) DB::connection('company')->table('fiscal_years')->insertGetId([
            'rank' => 1,
            'name' => 'FY 2082/83',
            'code' => 'FY2082',
            'start_date' => '2025-07-17',
            'end_date' => '2026-07-16',
            'is_current' => true,
            'allow_entry' => true,
            'is_active' => true,
            'is_closed' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
