<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Services;

use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Ibiz\Modules\Inventory\Models\Stock\StockMaster;
use Ibiz\Modules\Purchase\Exceptions\PurchaseBlockerException;
use Ibiz\Modules\Purchase\Models\PurchaseProposal;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Auto-reorder → PO proposal (inventory design §7).
 *
 * `generate()` scans the company stock masters for items at or below their
 * reorder point and writes a suggestion per line; regeneration replaces the
 * open rows for the scope so re-running is idempotent. `convert()` turns one
 * suggestion into a draft PO through {@see PurchaseOrderService} (online-only).
 */
final class ReorderProposalService
{
    public function __construct(protected PurchaseOrderService $orders) {}

    /**
     * Regenerate the open proposals for a branch (or every branch).
     *
     * @return Collection<int, PurchaseProposal>
     */
    public function generate(?int $branchId = null): Collection
    {
        return DB::connection('company')->transaction(function () use ($branchId): Collection {
            PurchaseProposal::query()
                ->where('status', 'open')
                ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
                ->delete();

            $masters = StockMaster::query()
                ->with('item')
                ->where('reorder_level', '>', 0)
                ->whereColumn('available_quantity', '<=', 'reorder_level')
                ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
                ->get();

            foreach ($masters as $master) {
                $item = $master->item;

                if ($item === null || ! $item->track_inventory || ! $item->is_active) {
                    continue;
                }

                $available = (float) $master->available_quantity;
                $target = (float) $master->maximum_stock_level > 0
                    ? (float) $master->maximum_stock_level
                    : (float) $master->reorder_level * 2;
                $suggested = round($target - $available, 3);

                if ($suggested <= 0) {
                    continue;
                }

                PurchaseProposal::create([
                    'branch_id' => $master->branch_id,
                    'item_id' => $master->item_id,
                    'item_variant_id' => $master->item_variant_id,
                    'available_quantity' => $available,
                    'reorder_level' => $master->reorder_level,
                    'target_quantity' => $target,
                    'suggested_quantity' => $suggested,
                    'status' => 'open',
                    'generated_at' => now(),
                ]);
            }

            return PurchaseProposal::query()
                ->where('status', 'open')
                ->with(['item', 'branch'])
                ->orderBy('id')
                ->get();
        });
    }

    /**
     * Convert an open proposal into a one-line draft PO.
     *
     * @param  array<string, mixed>  $data
     */
    public function convert(PurchaseProposal $proposal, array $data, int $userId): PurchaseProposal
    {
        return DB::connection('company')->transaction(function () use ($proposal, $data, $userId): PurchaseProposal {
            $locked = PurchaseProposal::query()
                ->whereKey($proposal->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== 'open') {
                throw new PurchaseBlockerException(
                    'proposal_not_open',
                    'Only an open purchase proposal can be converted.'
                );
            }

            $unitId = $this->mainUnitId((int) $locked->item_id);

            if ($unitId === null) {
                throw new PurchaseBlockerException(
                    'proposal_unit_missing',
                    'The item has no main unit; add one before converting the proposal.'
                );
            }

            $master = StockMaster::query()
                ->where('item_id', $locked->item_id)
                ->where('item_variant_id', $locked->item_variant_id)
                ->when($locked->branch_id !== null, fn ($query) => $query->where('branch_id', $locked->branch_id))
                ->orderBy('id')
                ->first();

            $unitCost = (int) ($master?->last_purchase_cost ?? 0);

            if ($unitCost <= 0) {
                $unitCost = (int) ($master?->average_cost ?? 0);
            }

            $order = $this->orders->create([
                'supplier_account_id' => $data['supplier_account_id'],
                'purchase_type_id' => $data['purchase_type_id'] ?? null,
                'branch_id' => $locked->branch_id ?? ($data['branch_id'] ?? null),
                'order_date' => $data['order_date'] ?? now()->toDateString(),
                'notes' => 'Auto-reorder proposal #'.$locked->id,
            ], [[
                'item_id' => $locked->item_id,
                'item_unit_id' => $unitId,
                'quantity_ordered' => (float) $locked->suggested_quantity,
                'unit_cost' => $unitCost,
            ]], $userId);

            $locked->status = 'converted';
            $locked->supplier_account_id = (int) $data['supplier_account_id'];
            $locked->purchase_order_id = $order->id;
            $locked->save();

            return $locked->fresh(['item', 'branch', 'purchaseOrder']);
        });
    }

    /**
     * Dismiss an open proposal without ordering.
     */
    public function dismiss(PurchaseProposal $proposal): PurchaseProposal
    {
        return DB::connection('company')->transaction(function () use ($proposal): PurchaseProposal {
            $locked = PurchaseProposal::query()
                ->whereKey($proposal->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === 'open') {
                $locked->status = 'dismissed';
                $locked->save();
            }

            return $locked->fresh(['item', 'branch']);
        });
    }

    private function mainUnitId(int $itemId): ?int
    {
        $id = ItemUnit::query()->where('item_id', $itemId)->where('is_main', true)->value('id');

        return $id !== null ? (int) $id : null;
    }
}
