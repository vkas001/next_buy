<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use Ibiz\Modules\Inventory\Exceptions\InsufficientStockException;
use Ibiz\Modules\Inventory\Services\StockMovementService;
use Ibiz\Modules\Inventory\Services\StockReservationService;
use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

/**
 * Reservation lifecycle (audit B4): reserve holds availability, consume moves
 * reserved stock out with the movement, release frees it.
 */
class StockReservationTest extends TenantTestCase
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

    public function test_reserve_reduces_availability_and_blocks_over_reserve(): void
    {
        $this->seedStock(100);

        $this->withinCompanyContext(function (): void {
            $this->reservations()->reserve(
                [$this->line(30)],
                'test_reservation',
                1,
                $this->fixtures['from_branch_id'],
                (int) $this->managementUser->id,
            );
        });

        $this->assertSame(30.0, $this->master('reserved_quantity'));
        $this->assertSame(70.0, $this->master('available_quantity'));

        $blocked = false;

        try {
            $this->withinCompanyContext(function (): void {
                $this->reservations()->reserve(
                    [$this->line(80)],
                    'test_reservation',
                    2,
                    $this->fixtures['from_branch_id'],
                    (int) $this->managementUser->id,
                );
            });
        } catch (InsufficientStockException) {
            $blocked = true;
        }

        $this->assertTrue($blocked, 'Reserving beyond available stock must be blocked.');
        $this->assertSame(30.0, $this->master('reserved_quantity'));
    }

    public function test_release_frees_reserved_stock(): void
    {
        $this->seedStock(100);

        $this->withinCompanyContext(function (): void {
            $this->reservations()->reserve(
                [$this->line(30)],
                'test_reservation',
                1,
                $this->fixtures['from_branch_id'],
                (int) $this->managementUser->id,
            );
        });

        $this->withinCompanyContext(function (): void {
            $this->reservations()->release('test_reservation', 1);
        });

        $this->assertSame(0.0, $this->master('reserved_quantity'));
        $this->assertSame(100.0, $this->master('available_quantity'));
    }

    public function test_outbound_movement_consumes_the_reservation(): void
    {
        $this->seedStock(100);

        $this->withinCompanyContext(function (): void {
            $this->reservations()->reserve(
                [$this->line(30)],
                'test_reservation',
                1,
                $this->fixtures['from_branch_id'],
                (int) $this->managementUser->id,
            );
        });

        $this->withinCompanyContext(function (): void {
            app(StockMovementService::class)->postMovement([
                'item_id' => $this->fixtures['item_id'],
                'item_unit_id' => $this->fixtures['item_unit_id'],
                'branch_id' => $this->fixtures['from_branch_id'],
                'fiscal_year_id' => $this->fixtures['fiscal_year_id'],
                'type_code' => 'adjustment_down',
                'quantity' => 30,
                'reference_type' => 'test_reservation',
                'reference_id' => 1,
                'created_by' => (int) $this->managementUser->id,
            ]);
        });

        $this->assertSame(0.0, $this->master('reserved_quantity'));
        $this->assertSame(70.0, $this->master('current_quantity'));
        $this->assertSame(70.0, $this->master('available_quantity'));
    }

    private function reservations(): StockReservationService
    {
        return app(StockReservationService::class);
    }

    /**
     * @return array<string, mixed>
     */
    private function line(float $quantity): array
    {
        return [
            'item_id' => $this->fixtures['item_id'],
            'item_unit_id' => $this->fixtures['item_unit_id'],
            'quantity' => $quantity,
        ];
    }

    private function seedStock(float $quantity): void
    {
        $this->authCompany()->postJson('/api/company/inventory/opening-stocks', [
            'branch_id' => $this->fixtures['from_branch_id'],
            'item_id' => $this->fixtures['item_id'],
            'item_unit_id' => $this->fixtures['item_unit_id'],
            'quantity' => $quantity,
            'unit_cost' => 100,
            'fiscal_year_id' => $this->fixtures['fiscal_year_id'],
        ])->assertStatus(201);
    }

    private function master(string $column): float
    {
        return (float) DB::connection('company')->table('stock_masters')
            ->where('branch_id', $this->fixtures['from_branch_id'])
            ->where('item_id', $this->fixtures['item_id'])
            ->value($column);
    }
}
