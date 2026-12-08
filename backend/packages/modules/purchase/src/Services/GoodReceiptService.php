<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Services;

use Ibiz\Modules\Inventory\Models\Stock\StockTransactionType;
use Ibiz\Modules\Inventory\Services\StockMovementService;
use Ibiz\Modules\Masters\Support\MoneyPrecision;
use Ibiz\Modules\Purchase\Exceptions\PurchaseBlockerException;
use Ibiz\Modules\Purchase\Models\GoodReceiptItem;
use Ibiz\Modules\Purchase\Models\GoodReceiptNote;
use Ibiz\Modules\Purchase\Models\PurchaseOrder;
use Ibiz\Modules\Purchase\Models\PurchaseOrderItem;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Owns the Good Receipt Note lifecycle (draft → confirmed | cancelled).
 *
 * GRN confirm is stock-only (design §3.2): it posts one `purchase_in` stock
 * movement per accepted line through the single inventory conduit
 * (StockMovementService, R3) and advances the linked PO line's
 * `quantity_received`. It NEVER creates supplier liability or vouchers — that
 * belongs to the purchase bill.
 */
class GoodReceiptService
{
    /** Absolute quantity tolerance for 3dp receipt quantities (design R59). */
    private const QUANTITY_TOLERANCE = 0.0005;

    public function __construct(
        protected StockMovementService $stockMovementService,
        protected LandedCostService $landedCosts
    ) {}

    /**
     * Create a draft GRN with its lines. Subtotal is recomputed server-side.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, int $userId): GoodReceiptNote
    {
        return $this->connection()->transaction(function () use ($data, $userId): GoodReceiptNote {
            $grn = GoodReceiptNote::create([
                'grn_number' => $data['grn_number'] ?? $this->generateGrnNumber(),
                'purchase_order_id' => $data['purchase_order_id'] ?? null,
                'supplier_account_id' => $data['supplier_account_id'],
                'received_by_user_id' => $userId,
                'receipt_date' => $data['receipt_date'],
                'supplier_invoice_number' => $data['supplier_invoice_number'] ?? null,
                'supplier_invoice_date' => $data['supplier_invoice_date'] ?? null,
                'status' => 'draft',
                'notes' => $data['notes'] ?? null,
            ]);

            $this->syncItems($grn, $data['items'] ?? []);
            $this->landedCosts->sync($grn, $data['landed_costs'] ?? [], $userId);

            return $grn->load('items', 'landedCosts');
        });
    }

    /**
     * Update a draft GRN. Confirmed/cancelled GRNs are immutable.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(GoodReceiptNote $grn, array $data): GoodReceiptNote
    {
        return $this->connection()->transaction(function () use ($grn, $data): GoodReceiptNote {
            $locked = GoodReceiptNote::query()->whereKey($grn->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'draft') {
                throw new PurchaseBlockerException(
                    'grn_not_editable',
                    "A {$locked->status} good receipt note cannot be edited."
                );
            }

            $header = [
                'purchase_order_id',
                'supplier_account_id',
                'receipt_date',
                'supplier_invoice_number',
                'supplier_invoice_date',
                'notes',
            ];

            foreach ($header as $field) {
                if (array_key_exists($field, $data)) {
                    $locked->{$field} = $data[$field];
                }
            }

            $locked->save();

            if (array_key_exists('items', $data)) {
                $locked->items()->delete();
                $this->syncItems($locked, $data['items']);
            }

            if (array_key_exists('landed_costs', $data)) {
                $userId = Auth::guard('api')->id() ?? Auth::id();
                $this->landedCosts->sync($locked, $data['landed_costs'], $userId !== null ? (int) $userId : null);
            }

            return $locked->load('items', 'landedCosts');
        });
    }

    /**
     * Confirm a draft GRN: post stock IN for every accepted line, advance the
     * linked PO line quantities, then derive the PO status.
     *
     * Row-locked and idempotent: confirming an already-confirmed GRN returns it
     * unchanged (no double stock, no double PO increment).
     */
    public function confirm(GoodReceiptNote $grn): GoodReceiptNote
    {
        return $this->connection()->transaction(function () use ($grn): GoodReceiptNote {
            $locked = GoodReceiptNote::query()->whereKey($grn->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === 'confirmed') {
                return $locked->load('items');
            }

            if ($locked->status === 'cancelled') {
                throw new PurchaseBlockerException(
                    'grn_cancelled',
                    'A cancelled good receipt note cannot be confirmed.'
                );
            }

            $userId = Auth::guard('api')->id() ?? Auth::id();

            // Allocate landed costs over the accepted lines, so the unit cost
            // each stock-in movement carries already includes its share
            // (design §15). Vouchers post after the movements succeed.
            $landedPlan = $this->landedCosts->plan($locked);
            $landed = $landedPlan['per_line'];

            foreach ($locked->items()->get() as $item) {
                $received = round((float) $item->quantity_received, 3);
                $accepted = round((float) $item->quantity_accepted, 3);
                $rejected = round((float) $item->quantity_rejected, 3);

                if (abs(($accepted + $rejected) - $received) > self::QUANTITY_TOLERANCE) {
                    throw new PurchaseBlockerException(
                        'grn_quantity_invariant',
                        'quantity_accepted + quantity_rejected must equal quantity_received for every line.'
                    );
                }

                if ($item->purchase_order_item_id !== null) {
                    $this->applyToPurchaseOrderItem(
                        $locked->purchase_order_id,
                        (int) $item->purchase_order_item_id,
                        $accepted,
                        $item->item_id
                    );
                }

                if ($accepted > 0) {
                    $uplift = (int) ($landed[(int) $item->id] ?? 0);

                    if ($uplift > 0) {
                        $item->landed_cost_amount = $uplift;
                        $item->save();
                    }

                    $this->stockMovementService->postMovement([
                        'item_id' => $item->item_id,
                        'item_unit_id' => $item->item_unit_id,
                        'stock_batch_id' => $item->stock_batch_id,
                        'branch_id' => config('tenant.branch_id'),
                        'fiscal_year_id' => config('tenant.fiscal_year_id'),
                        'type_code' => 'purchase_in',
                        'quantity' => $accepted,
                        'unit_cost' => $this->effectiveUnitCost($item, $accepted),
                        'batch_number' => $item->batch_number,
                        'manufacturing_date' => $item->manufacturing_date?->toDateString(),
                        'expiry_date' => $item->expiry_date?->toDateString(),
                        'received_date' => $locked->receipt_date?->toDateString(),
                        'reference_type' => 'good_receipt_note',
                        'reference_id' => $locked->getKey(),
                        'reference_number' => $locked->grn_number,
                        'narration' => 'Good receipt '.$locked->grn_number,
                        'transaction_date' => $locked->receipt_date,
                        'created_by' => $userId,
                    ]);
                }
            }

            if ($locked->purchase_order_id !== null) {
                $this->syncPurchaseOrderStatus((int) $locked->purchase_order_id);
            }

            $this->landedCosts->commit($locked, $landedPlan, $userId !== null ? (int) $userId : null);

            $locked->status = 'confirmed';
            $locked->save();

            return $locked->load('items');
        });
    }

    /**
     * Cancel a GRN. A draft is discarded with no stock effect; a confirmed GRN
     * is reversed (stock out per accepted line + PO quantity_received reverted).
     */
    public function cancel(GoodReceiptNote $grn): GoodReceiptNote
    {
        return $this->connection()->transaction(function () use ($grn): GoodReceiptNote {
            $locked = GoodReceiptNote::query()->whereKey($grn->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === 'cancelled') {
                return $locked->load('items');
            }

            if ($locked->status === 'confirmed') {
                $userId = Auth::guard('api')->id() ?? Auth::id();

                // Resolve the reversal transaction type once, not per line.
                $this->ensureReversalType();

                foreach ($locked->items()->get() as $item) {
                    $accepted = round((float) $item->quantity_accepted, 3);

                    if ($accepted <= 0) {
                        continue;
                    }

                    $this->stockMovementService->postMovement([
                        'item_id' => $item->item_id,
                        'item_unit_id' => $item->item_unit_id,
                        'stock_batch_id' => $item->stock_batch_id,
                        'branch_id' => config('tenant.branch_id'),
                        'fiscal_year_id' => config('tenant.fiscal_year_id'),
                        'type_code' => 'reverse_purchase_in',
                        'quantity' => $accepted,
                        'unit_cost' => $this->effectiveUnitCost($item, $accepted),
                        'reference_type' => 'good_receipt_note_reversal',
                        'reference_id' => $locked->getKey(),
                        'reference_number' => $locked->grn_number,
                        'narration' => 'Reversal of good receipt '.$locked->grn_number,
                        'transaction_date' => now()->toDateString(),
                        'created_by' => $userId,
                    ]);

                    if ($item->purchase_order_item_id !== null) {
                        $this->revertPurchaseOrderItem((int) $item->purchase_order_item_id, $accepted);
                    }
                }

                if ($locked->purchase_order_id !== null) {
                    $this->syncPurchaseOrderStatus((int) $locked->purchase_order_id);
                }

                $this->landedCosts->reverse($locked);
            }

            $locked->status = 'cancelled';
            $locked->save();

            return $locked->load('items');
        });
    }

    /**
     * Persist the lines of a GRN, recomputing subtotal from accepted × unit_cost.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    private function syncItems(GoodReceiptNote $grn, array $items): void
    {
        foreach ($items as $item) {
            $received = round((float) ($item['quantity_received'] ?? 0), 3);
            $accepted = round((float) ($item['quantity_accepted'] ?? 0), 3);
            $rejected = array_key_exists('quantity_rejected', $item) && $item['quantity_rejected'] !== null
                ? round((float) $item['quantity_rejected'], 3)
                : round($received - $accepted, 3);

            if (abs(($accepted + $rejected) - $received) > self::QUANTITY_TOLERANCE) {
                throw new PurchaseBlockerException(
                    'grn_quantity_invariant',
                    'quantity_accepted + quantity_rejected must equal quantity_received for every line.'
                );
            }

            $unitCost = (int) ($item['unit_cost'] ?? 0);

            $grn->items()->create([
                'purchase_order_item_id' => $item['purchase_order_item_id'] ?? null,
                'item_id' => $item['item_id'],
                'item_unit_id' => $item['item_unit_id'],
                'stock_batch_id' => $item['stock_batch_id'] ?? null,
                'quantity_received' => $received,
                'quantity_accepted' => $accepted,
                'quantity_rejected' => $rejected,
                'rejection_reason' => $item['rejection_reason'] ?? null,
                'unit_cost' => $unitCost,
                'subtotal' => MoneyPrecision::multiplyByQuantity($unitCost, $accepted),
                'batch_number' => $item['batch_number'] ?? null,
                'manufacturing_date' => $item['manufacturing_date'] ?? null,
                'expiry_date' => $item['expiry_date'] ?? null,
            ]);
        }
    }

    /**
     * Advance a linked PO line by the accepted quantity, blocking over-receive.
     */
    private function applyToPurchaseOrderItem(?int $purchaseOrderId, int $poItemId, float $accepted, int $itemId): void
    {
        $poItem = PurchaseOrderItem::query()->whereKey($poItemId)->lockForUpdate()->first();

        if ($poItem === null) {
            return;
        }

        if ($purchaseOrderId !== null && (int) $poItem->purchase_order_id !== $purchaseOrderId) {
            throw new PurchaseBlockerException(
                'bill_quantity_exceeds_grn_accepted_quantity',
                'The linked purchase order line does not belong to the purchase order being received.'
            );
        }

        if ((int) $poItem->item_id !== $itemId) {
            throw new PurchaseBlockerException(
                'bill_quantity_exceeds_grn_accepted_quantity',
                'The linked purchase order line is for a different item.'
            );
        }

        $newReceived = round((float) $poItem->quantity_received + $accepted, 3);

        if ($newReceived - (float) $poItem->quantity_ordered > self::QUANTITY_TOLERANCE) {
            throw new PurchaseBlockerException(
                'bill_quantity_exceeds_grn_accepted_quantity',
                'Received quantity exceeds the ordered quantity for this purchase order line.'
            );
        }

        $poItem->quantity_received = $newReceived;
        $poItem->save();
    }

    /**
     * Revert a PO line's received quantity when a confirmed GRN is cancelled.
     */
    private function revertPurchaseOrderItem(int $poItemId, float $accepted): void
    {
        $poItem = PurchaseOrderItem::query()->whereKey($poItemId)->lockForUpdate()->first();

        if ($poItem === null) {
            return;
        }

        $reverted = round((float) $poItem->quantity_received - $accepted, 3);

        $poItem->quantity_received = $reverted < 0 ? 0 : $reverted;
        $poItem->save();
    }

    /**
     * The per-entered-unit cost including the line's allocated landed cost, so
     * the stock movement capitalises the landed cost into the item's valuation.
     */
    private function effectiveUnitCost(GoodReceiptItem $item, float $accepted): int
    {
        $base = (int) $item->unit_cost;
        $landed = (int) ($item->landed_cost_amount ?? 0);

        if ($landed <= 0 || $accepted <= 0) {
            return $base;
        }

        return $base + (int) round($landed / $accepted);
    }

    /**
     * Derive the PO status from its per-line received quantities (never set
     * independently): fully_received when every line is complete, otherwise
     * partially_received when any line has receipts.
     */
    private function syncPurchaseOrderStatus(int $purchaseOrderId): void
    {
        $po = PurchaseOrder::query()->whereKey($purchaseOrderId)->lockForUpdate()->first();

        if ($po === null || $po->status === 'cancelled' || $po->status === 'draft') {
            return;
        }

        $items = PurchaseOrderItem::query()->where('purchase_order_id', $purchaseOrderId)->get();

        if ($items->isEmpty()) {
            return;
        }

        $anyReceived = false;
        $allFull = true;

        foreach ($items as $item) {
            $received = (float) $item->quantity_received;
            $ordered = (float) $item->quantity_ordered;

            if ($received > self::QUANTITY_TOLERANCE) {
                $anyReceived = true;
            }

            if ($received + self::QUANTITY_TOLERANCE < $ordered) {
                $allFull = false;
            }
        }

        if ($anyReceived && $allFull) {
            $status = 'fully_received';
        } elseif ($anyReceived) {
            $status = 'partially_received';
        } else {
            $status = 'submitted';
        }

        if ($po->status !== $status) {
            $po->status = $status;
            $po->save();
        }
    }

    /**
     * The inbound `purchase_in` type is seeded; its mirror is created on demand
     * so the reversal posts in the OUT direction (the movement service infers
     * direction from the persisted type row).
     */
    private function ensureReversalType(): void
    {
        StockTransactionType::query()->firstOrCreate(
            ['code' => 'reverse_purchase_in'],
            [
                'name' => 'Reverse Purchase In',
                'movement_type' => 'out',
                'affects_valuation' => true,
                'affects_accounting' => true,
            ]
        );
    }

    private function generateGrnNumber(): string
    {
        return 'GRN-'.now()->format('Ymd').'-'.strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
    }

    private function connection(): Connection
    {
        return DB::connection('company');
    }
}
