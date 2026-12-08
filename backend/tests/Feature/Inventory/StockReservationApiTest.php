<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use Ibiz\Modules\Inventory\Services\StockReservationService;
use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

/**
 * Stock reservation registry API: list + release.
 */
class StockReservationApiTest extends TenantTestCase
{
    use InteractsWithInventoryCompany;

    /** @var array<string, int> */
    private array $fixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installInventoryModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);
        $this->fixtures = $this->seedInventoryFixtures();
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_lists_and_releases_reservations(): void
    {
        $this->authCompany()->postJson('/api/company/inventory/opening-stocks', [
            'branch_id' => $this->fixtures['from_branch_id'],
            'item_id' => $this->fixtures['item_id'],
            'item_unit_id' => $this->fixtures['item_unit_id'],
            'quantity' => 100,
            'unit_cost' => 100,
            'fiscal_year_id' => $this->fixtures['fiscal_year_id'],
        ])->assertStatus(201);

        $this->withinCompanyContext(function (): void {
            app(StockReservationService::class)->reserve(
                [[
                    'item_id' => $this->fixtures['item_id'],
                    'item_unit_id' => $this->fixtures['item_unit_id'],
                    'quantity' => 30,
                ]],
                'sales_order',
                1,
                $this->fixtures['from_branch_id'],
                (int) $this->managementUser->id,
            );
        });

        $list = $this->authCompany()
            ->getJson('/api/company/inventory/stock-reservations?status=active')
            ->assertOk();

        $id = $list->json('data.0.id');
        $this->assertNotNull($id);
        $this->assertSame('active', $list->json('data.0.status'));

        $this->authCompany()
            ->postJson("/api/company/inventory/stock-reservations/{$id}/release")
            ->assertOk();

        $this->assertSame(
            0,
            DB::connection('company')->table('stock_reservations')->where('status', 'active')->count(),
        );
    }
}
