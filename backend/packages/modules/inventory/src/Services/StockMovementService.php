<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Services;

use Ibiz\Modules\Inventory\Exceptions\BatchNotSellableException;
use Ibiz\Modules\Inventory\Exceptions\InsufficientStockException;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemSerial;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Ibiz\Modules\Inventory\Models\Stock\StockBatch;
use Ibiz\Modules\Inventory\Models\Stock\StockMaster;
use Ibiz\Modules\Inventory\Models\Stock\StockReservation;
use Ibiz\Modules\Inventory\Models\Stock\StockTransaction;
use Ibiz\Modules\Inventory\Models\Stock\StockTransactionType;
use Ibiz\Modules\Masters\Support\MoneyPrecision;
use Ibiz\Modules\Setup\Models\CompanySetting;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Central service that owns every quantity mutation in the inventory module.
 *
 * Design rule R3: all quantity changes flow through postMovement(). No controller
 * or caller may mutate a StockMaster row outside of the transaction opened here,
 * and StockMaster rows are never deleted (a deleting guard aborts 409).
 */
class StockMovementService
{
    /** Absolute quantity tolerance for availability checks (design R59). */
    public const QUANTITY_TOLERANCE = 0.0001;

    /**
     * Canonical movement-type vocabulary. The key is the persisted
     * stock_transaction_types.code; the value is its direction.
     *
     * @var array<string, string>
     */
    public const CODE_TO_MOVEMENT = [
        'opening' => 'in',
        'purchase_in' => 'in',
        'reverse_purchase_in' => 'out',
        'sale_out' => 'out',
        'sale_return_in' => 'in',
        'purchase_return_out' => 'out',
        'adjustment_up' => 'in',
        'adjustment_down' => 'out',
        'transfer_out' => 'out',
        'transfer_in' => 'in',
        'reverse_transfer_out' => 'in',
        'reverse_transfer_in' => 'out',
        'production_in' => 'in',
        'production_out' => 'out',
        'damage' => 'out',
    ];

    /**
     * Post a single stock movement, updating the StockMaster aggregate and
     * persisting the StockTransaction ledger entry atomically.
     *
     * @param  array<string, mixed>  $data
     */
    public function postMovement(array $data): StockTransaction
    {
        // The aggregate + ledger live on the company connection, so the
        // transaction must run there too (the default connection is the tenant
        // DB) — otherwise a rejected movement would never roll back.
        return DB::connection('company')->transaction(function () use ($data): StockTransaction {
            $type = $this->resolveTransactionType($data);

            // Opt-in idempotency (sync/outbox replay): when the caller supplies
            // an idempotency_key, a previously-confirmed movement with that key
            // is returned instead of posting a duplicate.
            $idempotencyKey = $data['idempotency_key'] ?? null;

            if ($idempotencyKey !== null) {
                $existing = StockTransaction::query()
                    ->where('meta_data->idempotency_key', $idempotencyKey)
                    ->where('status', 'confirmed')
                    ->first();

                if ($existing !== null) {
                    return $existing;
                }
            }

            $movementType = $type->movement_type; // 'in' | 'out'

            // Normalize the entered quantity to the item's MAIN unit (design
            // §2.3/§4.2). `conversion_factor` is main-units-per-entered-unit
            // (1 Dozen = 12 Pcs => factor 12), so entered × factor = main qty.
            // The entered unit is retained on the transaction for audit.
            $enteredQty = (float) ($data['quantity'] ?? 0);
            $enteredUnitId = isset($data['item_unit_id']) ? (int) $data['item_unit_id'] : null;
            $mainUnitId = $this->mainUnitId((int) $data['item_id']) ?? $enteredUnitId;
            $factor = $enteredUnitId !== null ? $this->conversionFactor($enteredUnitId) : 1.0;
            $factor = $factor > 0 ? $factor : 1.0;

            $quantity = $enteredQty * $factor;

            $quantityIn = $movementType === 'in' ? $quantity : 0;
            $quantityOut = $movementType === 'out' ? $quantity : 0;

            $master = $this->findOrCreateMaster(array_merge($data, ['item_unit_id' => $mainUnitId]));

            $oldQty = (float) $master->current_quantity;
            $oldAvg = (int) $master->average_cost;

            // Unit cost is stated per entered unit; valuation is per main unit.
            $enteredCost = (int) ($data['unit_cost'] ?? 0);
            $inCost = $enteredCost !== 0 ? (int) round($enteredCost / $factor) : 0;

            // Costing method: weighted_average (default), fifo (batch items) or
            // standard. FIFO is applied to batch-tracked items only (batch
            // `unit_cost` = the cost layer); non-batch items fall back to
            // weighted average. Standard values the movement at the item's
            // standard cost and surfaces the actual-vs-standard variance.
            $costingMethod = $this->costingMethod();
            $standardCost = $costingMethod === 'standard' ? $this->standardCost((int) $data['item_id']) : null;
            $costVariance = null;
            $ledgerUnitCost = $inCost;
            $fifoResult = null;

            $newQty = $oldQty + $quantityIn - $quantityOut;

            // Negative-stock guard (design §4.3): outbound that would drive the
            // quantity below zero is BLOCKED unless the company explicitly
            // allows it. Inbound always heals negatives.
            if ($movementType === 'out'
                && $quantityOut > 0
                && $newQty < -self::QUANTITY_TOLERANCE
                && ! $this->allowNegativeStock()
            ) {
                throw InsufficientStockException::forItem(
                    (int) $data['item_id'],
                    isset($data['branch_id']) ? (int) $data['branch_id'] : null,
                    $oldQty,
                    $quantityOut,
                );
            }

            // Valuation (design §3). Quantities stay decimal; the money average
            // is exact integer math (R58).
            //
            // Standard costing: the movement is valued at the item's standard
            // cost so inventory and COGS (both directions) follow the standard
            // layer; the gap between the actual inbound cost and standard is a
            // purchase-price variance surfaced on the ledger (never absorbed).
            if ($type->affects_valuation && $standardCost !== null) {
                $newAvg = $standardCost;
                $ledgerUnitCost = $standardCost;

                if ($movementType === 'in' && $quantityIn > 0) {
                    $costVariance = $inCost - $standardCost;
                }
            } elseif ($movementType === 'in' && $quantityIn > 0 && $type->affects_valuation) {
                $newAvg = MoneyPrecision::weightedAverageCost($oldQty, $oldAvg, $quantityIn, $inCost);
            } else {
                // Outbound (and non-valuation movements) retain the existing average.
                $newAvg = $oldAvg;
            }

            $reserved = (float) $master->reserved_quantity;

            // Consume reservations atomically with the outbound movement
            // (design §8 / R4): reserved stock leaves instead of free stock.
            if ($movementType === 'out' && $quantityOut > 0) {
                $reserved = $this->consumeReservations($data, $quantityOut, $reserved);
            }

            $available = $newQty - $reserved;

            $master->current_quantity = $newQty;
            $master->reserved_quantity = $reserved;
            $master->available_quantity = $available < 0 ? 0 : $available;
            $master->average_cost = $newAvg;

            if ($movementType === 'in' && $inCost > 0) {
                $master->last_purchase_cost = $inCost;
            }

            // `unit_quantity` mirrors the main-unit balance (the master is kept
            // in the main unit; entered units live on the ledger rows).
            $master->unit_quantity = $newQty;

            $master->stock_status = $this->deriveStatus($newQty, (float) $master->reorder_level);
            $master->save();

            // Batch lifecycle (design §5): batch-tracked items create/merge a
            // batch on inbound and deplete one (explicit or FIFO-by-expiry) on
            // outbound. Runs in-transaction so a rejected batch rolls back.
            $stockBatchId = $data['stock_batch_id'] ?? null;

            if ($this->itemHasBatches((int) $data['item_id'])) {
                $actor = $data['created_by'] ?? Auth::guard('api')->id() ?? Auth::id();

                if ($movementType === 'in' && $quantityIn > 0) {
                    $stockBatchId = $this->postInboundBatch($data, $quantityIn, $inCost, $actor);
                } elseif ($movementType === 'out' && $quantityOut > 0) {
                    $fifoResult = $this->postOutboundBatches($data, $quantityOut);
                    $stockBatchId = $fifoResult['batch_id'];
                }
            }

            // FIFO: the ledger unit cost is the consumed layer cost (not the
            // caller-supplied cost), and the master `average_cost` becomes the
            // remaining-layer average so valuation stays consistent.
            if ($costingMethod === 'fifo' && $movementType === 'out' && $fifoResult !== null) {
                $ledgerUnitCost = $fifoResult['unit_cost'];
                $master->average_cost = $fifoResult['remaining_avg'];
                $master->save();
            }

            // Serial tracking (item types with has_serial_numbers): create
            // serials on inbound, mark them issued on outbound.
            if ($this->itemHasSerialNumbers((int) $data['item_id'])) {
                $this->syncSerials($data, $movementType, $quantityIn, $quantityOut);
            }

            $metaData = [];

            if ($idempotencyKey !== null) {
                $metaData['idempotency_key'] = $idempotencyKey;
            }

            // Standard costing variance: actual cost vs standard, per main unit
            // and in total, surfaced on the ledger row for costing/reporting.
            if ($costVariance !== null) {
                $metaData['standard_unit_cost'] = $standardCost;
                $metaData['actual_unit_cost'] = $inCost;
                $metaData['cost_variance'] = $costVariance;
                $metaData['cost_variance_total'] = MoneyPrecision::multiplyByQuantity($costVariance, $quantity);
            }

            $transaction = StockTransaction::create([
                'transaction_number' => $this->generateTransactionNumber(),
                'stock_transaction_type_id' => $type->id,
                'fiscal_year_id' => $data['fiscal_year_id'] ?? config('tenant.fiscal_year_id'),
                'branch_id' => $data['branch_id'] ?? config('tenant.branch_id'),
                'item_id' => $data['item_id'],
                'item_variant_id' => $data['item_variant_id'] ?? null,
                'item_unit_id' => $enteredUnitId,
                'stock_batch_id' => $stockBatchId,
                'stock_master_id' => $master->id,
                'quantity' => $quantity,
                'quantity_in_unit' => $enteredQty,
                'quantity_in' => $quantityIn,
                'quantity_out' => $quantityOut,
                'unit_cost' => $ledgerUnitCost,
                'balance_quantity' => $master->current_quantity,
                'reference_type' => $data['reference_type'] ?? 'manual',
                'reference_id' => $data['reference_id'] ?? $data['item_id'],
                'reference_number' => $data['reference_number'] ?? null,
                'status' => 'confirmed',
                'transaction_date' => $data['transaction_date'] ?? now(),
                'movement_date_en' => $data['movement_date_en'] ?? null,
                'movement_date_np' => $data['movement_date_np'] ?? null,
                'narration' => $data['narration'] ?? null,
                'notes' => $data['notes'] ?? null,
                'meta_data' => $metaData === [] ? null : $metaData,
                'created_by' => $data['created_by']
                    ?? Auth::guard('api')->id()
                    ?? Auth::id(),
            ]);

            return $transaction;
        });
    }

    /**
     * Whether the active company permits negative stock.
     *
     * Defaults to false (blocked) when the settings table/row is absent so a
     * half-provisioned company never silently oversells.
     */
    private function allowNegativeStock(): bool
    {
        try {
            return CompanySetting::allowNegativeStock();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * The active company's costing method, resolved locally so the inventory
     * module owns the `standard` method alongside the setup module's
     * weighted_average/fifo (never editing another module's enum).
     */
    private function costingMethod(): string
    {
        $method = CompanySetting::query()->value('costing_method');

        return in_array($method, ['fifo', 'standard'], true) ? (string) $method : 'weighted_average';
    }

    /**
     * The item's standard cost (minor units, per main unit). Null when unset
     * (0) so an unconfigured standard cost falls back to weighted average
     * rather than zeroing inventory valuation.
     */
    private function standardCost(int $itemId): ?int
    {
        $cost = (int) (Item::query()->whereKey($itemId)->value('standard_cost') ?? 0);

        return $cost > 0 ? $cost : null;
    }

    /**
     * Resolve the StockTransactionType from an explicit id or a type_code.
     *
     * @param  array<string, mixed>  $data
     */
    private function resolveTransactionType(array $data): StockTransactionType
    {
        if (! empty($data['stock_transaction_type_id'])) {
            $type = StockTransactionType::find($data['stock_transaction_type_id']);

            if ($type === null) {
                throw new RuntimeException('Stock transaction type not found: '.$data['stock_transaction_type_id']);
            }

            return $type;
        }

        $code = $data['type_code'] ?? null;

        if ($code === null) {
            throw new RuntimeException('Either stock_transaction_type_id or type_code is required.');
        }

        $type = StockTransactionType::where('code', $code)->first();

        if ($type === null) {
            // Fall back to the direction implied by the known code map so a
            // movement still posts even if the lookup row is missing.
            $movement = self::CODE_TO_MOVEMENT[$code] ?? 'in';

            $type = StockTransactionType::firstOrCreate(
                ['code' => $code],
                [
                    'name' => ucwords(str_replace('_', ' ', $code)),
                    'movement_type' => $movement,
                    'affects_valuation' => true,
                    'affects_accounting' => true,
                ]
            );
        }

        return $type;
    }

    /**
     * Find or create the StockMaster aggregate, locking it for update.
     *
     * Unique by branch_id, item_id, item_variant_id, item_unit_id. A concurrent
     * create race is absorbed by re-reading the row after a duplicate-key error
     * rather than surfacing a 500.
     *
     * @param  array<string, mixed>  $data
     */
    private function findOrCreateMaster(array $data): StockMaster
    {
        $branchId = $data['branch_id'] ?? null;
        $itemId = $data['item_id'];
        $variantId = $data['item_variant_id'] ?? null;
        $unitId = $data['item_unit_id'] ?? null;

        $master = StockMaster::where('branch_id', $branchId)
            ->where('item_id', $itemId)
            ->where('item_variant_id', $variantId)
            ->where('item_unit_id', $unitId)
            ->lockForUpdate()
            ->first();

        if ($master !== null) {
            return $master;
        }

        try {
            return StockMaster::create([
                'branch_id' => $branchId,
                'item_id' => $itemId,
                'item_variant_id' => $variantId,
                'item_unit_id' => $unitId,
                'opening_quantity' => 0,
                'opening_value' => 0,
                'current_quantity' => 0,
                'reserved_quantity' => 0,
                'available_quantity' => 0,
                'unit_quantity' => 0,
                'average_cost' => 0,
                'last_purchase_cost' => 0,
                'minimum_stock_level' => 0,
                'maximum_stock_level' => 0,
                'reorder_level' => 0,
                'stock_status' => 'healthy',
            ]);
        } catch (QueryException $exception) {
            // Lost the create race: another request inserted the same master.
            $master = StockMaster::where('branch_id', $branchId)
                ->where('item_id', $itemId)
                ->where('item_variant_id', $variantId)
                ->where('item_unit_id', $unitId)
                ->lockForUpdate()
                ->first();

            if ($master === null) {
                throw $exception;
            }

            return $master;
        }
    }

    private function conversionFactor(int $unitId): float
    {
        $unit = ItemUnit::find($unitId);

        return $unit?->conversion_factor ? (float) $unit->conversion_factor : 1.0;
    }

    /**
     * Whether the item's type is batch-tracked.
     */
    private function itemHasBatches(int $itemId): bool
    {
        return (bool) Item::query()
            ->whereKey($itemId)
            ->whereHas('itemType', fn ($query) => $query->where('has_batches', true))
            ->exists();
    }

    /**
     * Whether the item's type tracks serial numbers.
     */
    private function itemHasSerialNumbers(int $itemId): bool
    {
        return (bool) Item::query()
            ->whereKey($itemId)
            ->whereHas('itemType', fn ($query) => $query->where('has_serial_numbers', true))
            ->exists();
    }

    /**
     * Create serials on inbound (from `serials[]`), mark them issued on outbound
     * (explicit `serials[]`, else oldest in-stock first).
     *
     * @param  array<string, mixed>  $data
     */
    private function syncSerials(array $data, string $movementType, float $quantityIn, float $quantityOut): void
    {
        $itemId = (int) $data['item_id'];
        $variantId = isset($data['item_variant_id']) ? (int) $data['item_variant_id'] : null;
        $branchId = isset($data['branch_id']) ? (int) $data['branch_id'] : null;

        $serials = array_values(array_filter(
            array_map(fn ($value): string => is_string($value) ? trim($value) : '', (array) ($data['serials'] ?? [])),
            fn (string $value): bool => $value !== '',
        ));

        if ($movementType === 'in' && $quantityIn > 0) {
            foreach ($serials as $serial) {
                ItemSerial::query()->firstOrCreate(
                    ['item_id' => $itemId, 'item_variant_id' => $variantId, 'serial_number' => $serial],
                    [
                        'branch_id' => $branchId,
                        'status' => 'in_stock',
                        'stock_batch_id' => $data['stock_batch_id'] ?? null,
                        'reference_type' => $data['reference_type'] ?? null,
                        'reference_id' => $data['reference_id'] ?? null,
                    ],
                );
            }

            return;
        }

        if ($movementType === 'out' && $quantityOut > 0) {
            $query = ItemSerial::query()
                ->where('item_id', $itemId)
                ->where('item_variant_id', $variantId)
                ->where('status', 'in_stock');

            if ($serials !== []) {
                $query->whereIn('serial_number', $serials);
            }

            $rows = $query->orderBy('id')->limit((int) ceil($quantityOut))->get();

            foreach ($rows as $row) {
                $row->forceFill([
                    'status' => 'issued',
                    'issued_at' => now(),
                    'reference_type' => $data['reference_type'] ?? null,
                    'reference_id' => $data['reference_id'] ?? null,
                ])->save();
            }
        }
    }

    /**
     * Create or merge the inbound batch and return its id.
     *
     * @param  array<string, mixed>  $data
     */
    private function postInboundBatch(array $data, float $quantity, int $unitCost, ?int $userId): ?int
    {
        $itemId = (int) $data['item_id'];
        $variantId = isset($data['item_variant_id']) ? (int) $data['item_variant_id'] : null;
        $branchId = isset($data['branch_id']) ? (int) $data['branch_id'] : null;

        $batchNumber = trim((string) ($data['batch_number'] ?? ''));

        if ($batchNumber === '') {
            $batchNumber = 'BATCH-'.now()->format('Ymd').'-'.strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
        }

        if (! empty($data['stock_batch_id'])) {
            $existing = StockBatch::query()->whereKey($data['stock_batch_id'])->lockForUpdate()->first();

            if ($existing !== null) {
                $existing->current_quantity = (float) $existing->current_quantity + $quantity;
                $existing->initial_quantity = (float) $existing->initial_quantity + $quantity;
                $existing->status = 'active';
                if ($unitCost > 0) {
                    $existing->unit_cost = $unitCost;
                }
                $existing->save();

                return (int) $existing->id;
            }
        }

        $batch = StockBatch::query()
            ->where('branch_id', $branchId)
            ->where('item_id', $itemId)
            ->where('item_variant_id', $variantId)
            ->where('batch_number', $batchNumber)
            ->lockForUpdate()
            ->first();

        if ($batch === null) {
            $batch = StockBatch::create([
                'branch_id' => $branchId,
                'item_id' => $itemId,
                'item_variant_id' => $variantId,
                'batch_number' => $batchNumber,
                'supplier_batch_number' => $data['supplier_batch_number'] ?? null,
                'manufacturing_date' => $data['manufacturing_date'] ?? null,
                'expiry_date' => $data['expiry_date'] ?? null,
                'received_date' => $data['received_date'] ?? now()->toDateString(),
                'initial_quantity' => $quantity,
                'current_quantity' => $quantity,
                'unit_cost' => $unitCost,
                'status' => 'active',
                'reference_type' => $data['reference_type'] ?? null,
                'reference_id' => isset($data['reference_id']) ? (int) $data['reference_id'] : null,
            ]);
        } else {
            $batch->current_quantity = (float) $batch->current_quantity + $quantity;
            $batch->initial_quantity = (float) $batch->initial_quantity + $quantity;
            if ($unitCost > 0) {
                $batch->unit_cost = $unitCost;
            }
            if (($batch->status ?? 'active') !== 'active') {
                $batch->status = 'active';
            }
            $batch->save();
        }

        return (int) $batch->id;
    }

    /**
     * Deplete a batch for an outbound movement (explicit batch, else
     * FIFO-by-expiry). Returns the primary batch id referenced by the ledger.
     *
     * @param  array<string, mixed>  $data
     */
    /**
     * Deplete one or more batches on outbound and surface the consumed cost.
     *
     * @return array{batch_id: int|null, unit_cost: int, remaining_avg: int}
     */
    private function postOutboundBatches(array $data, float $quantity): array
    {
        $itemId = (int) $data['item_id'];
        $variantId = isset($data['item_variant_id']) ? (int) $data['item_variant_id'] : null;
        $branchId = isset($data['branch_id']) ? (int) $data['branch_id'] : null;
        $today = now()->toDateString();

        $consumedCost = 0;
        $consumedQty = 0.0;
        $primary = null;

        if (! empty($data['stock_batch_id'])) {
            $batch = StockBatch::query()->whereKey($data['stock_batch_id'])->lockForUpdate()->first();

            if ($batch === null) {
                throw InsufficientStockException::forItem($itemId, $branchId, 0, $quantity);
            }

            $this->assertBatchSellable($batch, $today);

            $available = (float) $batch->current_quantity;

            if ($available + self::QUANTITY_TOLERANCE < $quantity) {
                throw InsufficientStockException::forItem($itemId, $branchId, $available, $quantity);
            }

            $consumedCost += (int) round($quantity * (int) $batch->unit_cost);
            $consumedQty += $quantity;
            $this->depleteBatch($batch, $quantity);
            $primary = (int) $batch->id;
        } else {
            $batches = StockBatch::query()
                ->where('branch_id', $branchId)
                ->where('item_id', $itemId)
                ->where('item_variant_id', $variantId)
                ->where('status', 'active')
                ->where('current_quantity', '>', self::QUANTITY_TOLERANCE)
                ->where(function ($query) use ($today): void {
                    $query->whereNull('expiry_date')->orWhere('expiry_date', '>=', $today);
                })
                ->orderByRaw('expiry_date IS NULL')
                ->orderBy('expiry_date')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $remaining = $quantity;

            foreach ($batches as $batch) {
                if ($remaining <= self::QUANTITY_TOLERANCE) {
                    break;
                }

                $take = min((float) $batch->current_quantity, $remaining);
                $consumedCost += (int) round($take * (int) $batch->unit_cost);
                $consumedQty += $take;
                $this->depleteBatch($batch, $take);

                $primary ??= (int) $batch->id;
                $remaining -= $take;
            }

            if ($remaining > self::QUANTITY_TOLERANCE) {
                throw InsufficientStockException::forItem($itemId, $branchId, $quantity - $remaining, $quantity);
            }
        }

        return [
            'batch_id' => $primary,
            'unit_cost' => $consumedQty > 0 ? (int) round($consumedCost / $consumedQty) : 0,
            'remaining_avg' => $this->remainingLayerAvg($itemId, $variantId, $branchId),
        ];
    }

    /**
     * Remaining active-batch weighted average (FIFO valuation after a depletion).
     */
    private function remainingLayerAvg(int $itemId, ?int $variantId, ?int $branchId): int
    {
        $rows = StockBatch::query()
            ->where('branch_id', $branchId)
            ->where('item_id', $itemId)
            ->where('item_variant_id', $variantId)
            ->where('status', 'active')
            ->where('current_quantity', '>', self::QUANTITY_TOLERANCE)
            ->get(['current_quantity', 'unit_cost']);

        $qty = 0.0;
        $value = 0;

        foreach ($rows as $row) {
            $rowQty = (float) $row->current_quantity;
            $qty += $rowQty;
            $value += (int) round($rowQty * (int) $row->unit_cost);
        }

        return $qty > self::QUANTITY_TOLERANCE ? (int) round($value / $qty) : 0;
    }

    private function depleteBatch(StockBatch $batch, float $quantity): void
    {
        $left = (float) $batch->current_quantity - $quantity;
        $batch->current_quantity = $left <= self::QUANTITY_TOLERANCE ? 0 : $left;

        if ((float) $batch->current_quantity <= 0) {
            $batch->status = 'depleted';
        }

        $batch->save();
    }

    private function assertBatchSellable(StockBatch $batch, string $today): void
    {
        if ($batch->status === 'blocked') {
            throw BatchNotSellableException::blocked((string) $batch->batch_number);
        }

        if ($batch->expiry_date !== null && $batch->expiry_date->toDateString() < $today) {
            throw BatchNotSellableException::expired((string) $batch->batch_number);
        }
    }

    /**
     * Consume active reservations for the posting source document, returning
     * the remaining reserved quantity for the master.
     *
     * @param  array<string, mixed>  $data
     */
    private function consumeReservations(array $data, float $quantityOut, float $reserved): float
    {
        $referenceType = $data['reference_type'] ?? null;
        $referenceId = $data['reference_id'] ?? null;

        if ($referenceType === null || $referenceId === null || $referenceType === 'manual') {
            return $reserved;
        }

        $reservations = StockReservation::query()
            ->where('status', 'active')
            ->where('reference_type', $referenceType)
            ->where('reference_id', $referenceId)
            ->where('item_id', $data['item_id'])
            ->where('item_variant_id', $data['item_variant_id'] ?? null)
            ->lockForUpdate()
            ->get();

        $remaining = $quantityOut;

        foreach ($reservations as $reservation) {
            if ($remaining <= 0) {
                break;
            }

            $take = min((float) $reservation->quantity, $remaining);
            $left = (float) $reservation->quantity - $take;

            if ($left <= self::QUANTITY_TOLERANCE) {
                $left = 0.0;
                $reservation->status = 'consumed';
                $reservation->consumed_at = now();
            }

            $reservation->quantity = $left;
            $reservation->save();

            $reserved -= $take;
            $remaining -= $take;
        }

        return max(0, $reserved);
    }

    /**
     * The item's main (base) unit id — the unit all quantities are stored in.
     */
    private function mainUnitId(int $itemId): ?int
    {
        $id = ItemUnit::where('item_id', $itemId)->where('is_main', true)->value('id');

        return $id !== null ? (int) $id : null;
    }

    private function deriveStatus(float $currentQuantity, float $reorderLevel): string
    {
        if ($currentQuantity <= 0) {
            return 'out';
        }

        if ($reorderLevel > 0 && $currentQuantity <= $reorderLevel) {
            return 'low';
        }

        return 'healthy';
    }

    private function generateTransactionNumber(): string
    {
        return strtoupper(uniqid('STX-')).'-'.substr((string) mt_rand(1000, 9999), 0, 4);
    }
}
