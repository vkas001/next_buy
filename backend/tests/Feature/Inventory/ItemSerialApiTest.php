<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use Ibiz\Modules\Inventory\Services\StockMovementService;
use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

/**
 * Serial tracking: inbound movements register serials, outbound movements
 * (explicit or oldest-first) mark them issued, and the registry is readable.
 */
class ItemSerialApiTest extends TenantTestCase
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

        DB::connection('company')->table('item_types')
            ->where('id', $this->fixtures['item_type_id'])
            ->update(['has_serial_numbers' => true]);
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_inbound_registers_serials_and_outbound_issues_them(): void
    {
        $base = [
            'item_id' => $this->fixtures['item_id'],
            'item_unit_id' => $this->fixtures['item_unit_id'],
            'branch_id' => $this->fixtures['from_branch_id'],
            'fiscal_year_id' => $this->fixtures['fiscal_year_id'],
            'reference_type' => 'test',
            'reference_id' => 1,
            'created_by' => (int) $this->managementUser->id,
        ];

        $this->withinCompanyContext(function () use ($base): void {
            app(StockMovementService::class)->postMovement($base + [
                'type_code' => 'adjustment_up',
                'quantity' => 2,
                'unit_cost' => 100,
                'serials' => ['SN-1', 'SN-2'],
            ]);
        });

        $this->assertSame(
            2,
            DB::connection('company')->table('item_serials')->where('status', 'in_stock')->count(),
        );

        $this->withinCompanyContext(function () use ($base): void {
            app(StockMovementService::class)->postMovement($base + [
                'type_code' => 'adjustment_down',
                'quantity' => 1,
                'reference_id' => 2,
            ]);
        });

        $this->assertSame(
            1,
            DB::connection('company')->table('item_serials')->where('status', 'issued')->count(),
        );
        $this->assertSame(
            1,
            DB::connection('company')->table('item_serials')->where('status', 'in_stock')->count(),
        );

        $this->authCompany()
            ->getJson('/api/company/inventory/item-serials?status=issued')
            ->assertOk()
            ->assertJsonPath('data.0.status', 'issued');
    }
}
