<?php

declare(strict_types=1);

namespace Tests\Feature\Commissions;

use Ibiz\Modules\Commissions\Models\CommissionEntry;
use Ibiz\Modules\Commissions\Observers\SalesDocumentObserver;
use Ibiz\Modules\Sales\Models\SalesDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * Company-tier commissions API: rule CRUD (with exclusive targets), the
 * read-only commission-entry projection derived from posted sales, the
 * rule-resolution specificity ladder, category-scoped bases, the observer hook
 * and per-seller metrics.
 */
class CommissionsModuleApiTest extends CommissionsTenantTestCase
{
    use InteractsWithCommissionsCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installCommissionsModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase((int) $this->company->id);
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_routes_are_registered_under_the_module_prefix_and_tables_exist(): void
    {
        $expected = [
            'commission-rules.index',
            'commission-rules.store',
            'commission-rules.show',
            'commission-rules.update',
            'commission-rules.destroy',
            'commission-entries.index',
            'commission-entries.generate',
            'commission-seller-metrics.index',
        ];

        foreach ($expected as $name) {
            $this->assertTrue(
                Route::getRoutes()->hasNamedRoute($name),
                "Expected route [{$name}] to be registered."
            );
        }

        $store = Route::getRoutes()->getByName('commission-rules.store');
        $this->assertNotNull($store);
        $this->assertSame('api/company/commissions/rules', $store->uri());
        $this->assertContains('module.enabled:commissions', $store->gatherMiddleware());
        $this->assertContains('ensure.token.tenant.matches', $store->gatherMiddleware());
        $this->assertContains('throttle:tenant-api', $store->gatherMiddleware());
        $this->assertContains('permission:commission:manage', $store->gatherMiddleware());

        $index = Route::getRoutes()->getByName('commission-rules.index');
        $this->assertNotNull($index);
        $this->assertContains('permission:commission:view', $index->gatherMiddleware());

        $connection = Schema::connection('company');
        foreach (['commission_core_marker', 'commission_rules', 'commission_entries'] as $table) {
            $this->assertTrue($connection->hasTable($table), "Expected table [{$table}] to exist.");
        }
    }

    public function test_commission_rule_crud(): void
    {
        $create = $this->authCompany()->postJson('/api/company/commissions/rules', [
            'name' => 'Sales floor 5%',
            'commission_type' => 'percentage',
            'rate_bps' => 500,
            'effective_from' => '2026-01-01',
        ]);

        $create->assertCreated();
        $create->assertJsonPath('data.commission_type', 'percentage');
        $create->assertJsonPath('data.rate_bps', 500);
        $id = (int) $create->json('data.id');

        $this->authCompany()->getJson('/api/company/commissions/rules')
            ->assertOk()
            ->assertJsonPath('data.0.id', $id);

        $this->authCompany()->putJson('/api/company/commissions/rules/'.$id, [
            'name' => 'Sales floor 7%',
            'commission_type' => 'percentage',
            'rate_bps' => 700,
            'effective_from' => '2026-01-01',
        ])->assertOk()->assertJsonPath('data.rate_bps', 700);

        $this->authCompany()->getJson('/api/company/commissions/rules/'.$id)
            ->assertOk()
            ->assertJsonPath('data.name', 'Sales floor 7%');

        $this->authCompany()->deleteJson('/api/company/commissions/rules/'.$id)->assertOk();

        $this->authCompany()->getJson('/api/company/commissions/rules/'.$id)->assertNotFound();
    }

    public function test_rule_targets_are_mutually_exclusive(): void
    {
        $this->authCompany()->postJson('/api/company/commissions/rules', [
            'name' => 'Bad rule',
            'employee_id' => 7,
            'role_id' => 3,
            'commission_type' => 'percentage',
            'rate_bps' => 500,
            'effective_from' => '2026-01-01',
        ])->assertStatus(422)->assertJsonValidationErrors(['employee_id']);
    }

    public function test_projects_a_percentage_entry_from_a_posted_sale_and_is_idempotent(): void
    {
        $this->authCompany()->postJson('/api/company/commissions/rules', [
            'name' => 'Seller 7 5%',
            'employee_id' => 7,
            'commission_type' => 'percentage',
            'rate_bps' => 500,
            'effective_from' => '2026-01-01',
        ])->assertCreated();

        $this->makePostedSale(7, 100000, '2026-10-01');

        $this->authCompany()->postJson('/api/company/commissions/entries/generate')
            ->assertOk()
            ->assertJsonPath('data.generated', 1);

        $entries = $this->authCompany()->getJson('/api/company/commissions/entries?employee_id=7');
        $entries->assertOk();
        $entries->assertJsonCount(1, 'data');
        $entries->assertJsonPath('data.0.base_amount_minor', 100000);
        $entries->assertJsonPath('data.0.commission_minor', 5000);
        $entries->assertJsonPath('data.0.employee_id', 7);

        // Idempotent: a second run never double-counts.
        $this->authCompany()->postJson('/api/company/commissions/entries/generate')->assertOk();

        $this->onCompany((int) $this->company->id, function (): void {
            $this->assertSame(1, CommissionEntry::query()->count());
        });
    }

    public function test_employee_rule_beats_global_rule(): void
    {
        $this->authCompany()->postJson('/api/company/commissions/rules', [
            'name' => 'Global 1%',
            'commission_type' => 'percentage',
            'rate_bps' => 100,
            'effective_from' => '2026-01-01',
        ])->assertCreated();

        $this->authCompany()->postJson('/api/company/commissions/rules', [
            'name' => 'Seller 7 5%',
            'employee_id' => 7,
            'commission_type' => 'percentage',
            'rate_bps' => 500,
            'effective_from' => '2026-01-01',
        ])->assertCreated();

        $this->makePostedSale(7, 100000, '2026-10-01');
        $this->authCompany()->postJson('/api/company/commissions/entries/generate')->assertOk();

        $this->authCompany()->getJson('/api/company/commissions/entries?employee_id=7')
            ->assertOk()
            ->assertJsonPath('data.0.commission_minor', 5000);
    }

    public function test_role_rule_applies_to_a_seller_holding_the_role(): void
    {
        $roleId = $this->makeCompanyRole('Floor staff');

        $this->authCompany()->postJson('/api/company/commissions/rules', [
            'name' => 'Floor staff 2%',
            'role_id' => $roleId,
            'commission_type' => 'percentage',
            'rate_bps' => 200,
            'effective_from' => '2026-01-01',
        ])->assertCreated();

        $this->assignSellerRole(7, $roleId);
        $this->makePostedSale(7, 100000, '2026-10-01');

        $this->authCompany()->postJson('/api/company/commissions/entries/generate')->assertOk();

        $this->authCompany()->getJson('/api/company/commissions/entries?employee_id=7')
            ->assertOk()
            ->assertJsonPath('data.0.commission_minor', 2000);
    }

    public function test_category_rule_uses_only_the_matching_lines_as_base(): void
    {
        $fixtures = $this->seedItemFixtures();

        $this->authCompany()->postJson('/api/company/commissions/rules', [
            'name' => 'Beverages 10%',
            'item_group_id' => $fixtures['item_group_id'],
            'commission_type' => 'percentage',
            'rate_bps' => 1000,
            'effective_from' => '2026-01-01',
        ])->assertCreated();

        // Document total is deliberately different from the category line net:
        // 2 x 30000 - 0 = 60000 line net, so the base must be 60000.
        $this->makePostedSale(9, 999999, '2026-10-01', [[
            'item_id' => $fixtures['item_id'],
            'item_unit_id' => $fixtures['item_unit_id'],
            'quantity' => 2,
            'unit_price' => 30000,
        ]]);

        $this->authCompany()->postJson('/api/company/commissions/entries/generate')->assertOk();

        $this->authCompany()->getJson('/api/company/commissions/entries?employee_id=9')
            ->assertOk()
            ->assertJsonPath('data.0.base_amount_minor', 60000)
            ->assertJsonPath('data.0.commission_minor', 6000);
    }

    public function test_observer_projects_when_a_sale_is_posted(): void
    {
        $this->authCompany()->postJson('/api/company/commissions/rules', [
            'name' => 'Seller 7 flat',
            'employee_id' => 7,
            'commission_type' => 'flat',
            'flat_minor' => 2500,
            'effective_from' => '2026-01-01',
        ])->assertCreated();

        $this->onCompany((int) $this->company->id, function (): void {
            $document = new SalesDocument;
            $document->forceFill([
                'id' => 987654,
                'document_number' => 'INV-OBS-1',
                'created_by_user_id' => 7,
                'total_amount' => 100000,
                'document_status' => 'posted',
                'document_date' => '2026-10-01',
            ]);

            app(SalesDocumentObserver::class)->updated($document);

            $entry = CommissionEntry::query()->where('sales_document_id', 987654)->firstOrFail();
            $this->assertSame(2500, (int) $entry->commission_minor);
            $this->assertSame(100000, (int) $entry->base_amount_minor);
        });
    }

    public function test_seller_metrics_report_sales_total_and_average_basket(): void
    {
        $this->makePostedSale(7, 100000, '2026-10-01');
        $this->makePostedSale(7, 250000, '2026-10-02');
        $this->makePostedSale(8, 40000, '2026-10-02');

        $response = $this->authCompany()->getJson('/api/company/commissions/seller-metrics');
        $response->assertOk();

        $rows = collect($response->json('data'))->keyBy('employee_id');

        $this->assertSame(2, $rows[7]['sales_count']);
        $this->assertSame(350000, $rows[7]['sales_total_minor']);
        $this->assertSame(175000, $rows[7]['average_basket_minor']);

        $this->assertSame(1, $rows[8]['sales_count']);
        $this->assertSame(40000, $rows[8]['average_basket_minor']);
    }

    private function makeCompanyRole(string $name): int
    {
        return $this->onCompany((int) $this->company->id, function () use ($name): int {
            return (int) DB::connection('company')->table('roles')->insertGetId([
                'name' => $name,
                'guard_name' => 'api',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }
}
