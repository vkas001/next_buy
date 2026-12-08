<?php

declare(strict_types=1);

namespace Ibiz\Modules\Warehouse\Services;

use Ibiz\Modules\Inventory\Services\StockMovementService;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Ibiz\Modules\Warehouse\Models\CrossDockRecord;
use Ibiz\Modules\Warehouse\Models\PickTask;
use Ibiz\Modules\Warehouse\Models\PickWave;
use Ibiz\Modules\Warehouse\Models\PutawayRule;
use Ibiz\Modules\Warehouse\Models\StockCount;
use Ibiz\Modules\Warehouse\Models\StockCountLine;
use Ibiz\Modules\Warehouse\Models\WarehouseLocation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Warehouse operations engine (design §15 additions). Everything here is a
 * warehouse-ops slice OVER the inventory ledger: it never mutates stock itself.
 * The only stock-changing path is StockMovementService (R3) — count approvals
 * post `adjustment_up`/`adjustment_down` movements through it, idempotently.
 */
class WarehouseService
{
    public function __construct(
        private readonly StockMovementService $stockMovement,
    ) {}

    /**
     * Resolve the directed putaway target for an incoming item. The highest
     * priority (lowest number) active rule that matches the item, its group, or
     * is a catch-all wins. `nearest` rules resolve to the first active location
     * of the target's type.
     *
     * @param  array<string, mixed>  $context  item_id, item_group_id?, branch_id?
     */
    public function resolvePutaway(array $context): ?WarehouseLocation
    {
        $itemId = isset($context['item_id']) ? (int) $context['item_id'] : null;
        $groupId = isset($context['item_group_id'])
            ? (int) $context['item_group_id']
            : $this->itemGroupId($itemId);

        $rule = PutawayRule::query()
            ->where('is_active', true)
            ->where(function ($query) use ($itemId, $groupId): void {
                $query->where(function ($inner): void {
                    $inner->whereNull('item_id')->whereNull('item_group_id');
                });

                if ($itemId !== null) {
                    $query->orWhere('item_id', $itemId);
                }

                if ($groupId !== null) {
                    $query->orWhere('item_group_id', $groupId);
                }
            })
            ->orderBy('priority')
            ->orderBy('id')
            ->first();

        if ($rule === null) {
            return null;
        }

        $target = $rule->to_location_id !== null
            ? WarehouseLocation::query()->find($rule->to_location_id)
            : null;

        if ($rule->strategy !== PutawayRule::STRATEGY_NEAREST) {
            return $target;
        }

        $type = $target?->type;

        if ($type === null) {
            return null;
        }

        return WarehouseLocation::query()
            ->where('type', $type)
            ->where('is_active', true)
            ->when(isset($context['branch_id']), fn ($query) => $query->where('branch_id', (int) $context['branch_id']))
            ->orderBy('code')
            ->first();
    }

    /**
     * Create a pick wave. Tasks come from explicit `lines`, or from the active
     * stock reservations of `reference_type`/`reference_id` when lines are
     * omitted.
     *
     * @param  array<string, mixed>  $data
     */
    public function createWave(array $data, ?int $userId = null): PickWave
    {
        return DB::connection('company')->transaction(function () use ($data, $userId): PickWave {
            $wave = PickWave::query()->create([
                'wave_number' => $this->nextWaveNumber(),
                'branch_id' => isset($data['branch_id']) ? (int) $data['branch_id'] : null,
                'location_id' => isset($data['location_id']) ? (int) $data['location_id'] : null,
                'strategy' => (string) ($data['strategy'] ?? PickWave::STRATEGY_DISCRETE),
                'status' => PickWave::STATUS_DRAFT,
                'notes' => $data['notes'] ?? null,
                'created_by' => $userId,
            ]);

            $lines = is_array($data['lines'] ?? null) ? $data['lines'] : [];

            if ($lines === [] && isset($data['reference_type'], $data['reference_id'])) {
                $lines = $this->reservationLines((string) $data['reference_type'], (int) $data['reference_id']);
            }

            foreach ($lines as $line) {
                $wave->tasks()->create([
                    'item_id' => (int) $line['item_id'],
                    'item_variant_id' => isset($line['item_variant_id']) ? (int) $line['item_variant_id'] : null,
                    'item_unit_id' => isset($line['item_unit_id']) ? (int) $line['item_unit_id'] : null,
                    'from_location_id' => isset($line['from_location_id']) ? (int) $line['from_location_id'] : $wave->location_id,
                    'stock_reservation_id' => isset($line['stock_reservation_id']) ? (int) $line['stock_reservation_id'] : null,
                    'quantity' => (float) $line['quantity'],
                    'reference_type' => $line['reference_type'] ?? $data['reference_type'] ?? null,
                    'reference_id' => $line['reference_id'] ?? $data['reference_id'] ?? null,
                    'status' => PickTask::STATUS_PENDING,
                    'created_by' => $userId,
                ]);
            }

            return $wave->load('tasks');
        });
    }

    public function releaseWave(PickWave $wave): PickWave
    {
        if ($wave->status !== PickWave::STATUS_DRAFT) {
            throw ValidationException::withMessages([
                'status' => ["Cannot release a wave in status [{$wave->status}]."],
            ]);
        }

        if ($wave->tasks()->count() === 0) {
            throw ValidationException::withMessages([
                'lines' => ['A wave must have at least one pick task before release.'],
            ]);
        }

        $wave->status = PickWave::STATUS_RELEASED;
        $wave->released_at = now();
        $wave->save();

        return $wave->refresh()->load('tasks');
    }

    /**
     * Record a picked quantity on a task. Picking is stock-neutral; a short pick
     * is flagged rather than blocked.
     */
    public function pickTask(PickTask $task, float $picked, ?int $userId = null): PickTask
    {
        $wave = $task->wave;

        if ($wave === null || $wave->status === PickWave::STATUS_CANCELLED) {
            throw ValidationException::withMessages([
                'task' => ['Cannot pick a task on a cancelled wave.'],
            ]);
        }

        if ($picked < 0) {
            throw ValidationException::withMessages([
                'picked_quantity' => ['The picked quantity cannot be negative.'],
            ]);
        }

        $task->picked_quantity = $picked;
        $task->status = $picked + StockMovementService::QUANTITY_TOLERANCE >= (float) $task->quantity
            ? PickTask::STATUS_PICKED
            : PickTask::STATUS_SHORT;
        $task->picked_at = now();
        $task->save();

        if ($wave->status === PickWave::STATUS_RELEASED) {
            $wave->status = PickWave::STATUS_PICKING;
            $wave->save();
        }

        return $task->refresh();
    }

    public function completeWave(PickWave $wave): PickWave
    {
        if ($wave->status === PickWave::STATUS_CANCELLED) {
            throw ValidationException::withMessages([
                'status' => ['Cannot complete a cancelled wave.'],
            ]);
        }

        $wave->status = PickWave::STATUS_PICKED;
        $wave->picked_at = now();
        $wave->save();

        return $wave->refresh()->load('tasks');
    }

    public function cancelWave(PickWave $wave): PickWave
    {
        $wave->status = PickWave::STATUS_CANCELLED;
        $wave->save();

        $wave->tasks()->where('status', PickTask::STATUS_PENDING)->update([
            'status' => PickTask::STATUS_CANCELLED,
            'updated_at' => now(),
        ]);

        return $wave->refresh()->load('tasks');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createCrossDock(array $data, ?int $userId = null): CrossDockRecord
    {
        return CrossDockRecord::query()->create([
            'branch_id' => isset($data['branch_id']) ? (int) $data['branch_id'] : null,
            'item_id' => (int) $data['item_id'],
            'item_variant_id' => isset($data['item_variant_id']) ? (int) $data['item_variant_id'] : null,
            'item_unit_id' => isset($data['item_unit_id']) ? (int) $data['item_unit_id'] : null,
            'inbound_location_id' => isset($data['inbound_location_id']) ? (int) $data['inbound_location_id'] : null,
            'outbound_location_id' => isset($data['outbound_location_id']) ? (int) $data['outbound_location_id'] : null,
            'quantity' => (float) $data['quantity'],
            'inbound_reference_type' => $data['inbound_reference_type'] ?? null,
            'inbound_reference_id' => isset($data['inbound_reference_id']) ? (int) $data['inbound_reference_id'] : null,
            'outbound_reference_type' => $data['outbound_reference_type'] ?? null,
            'outbound_reference_id' => isset($data['outbound_reference_id']) ? (int) $data['outbound_reference_id'] : null,
            'status' => (string) ($data['status'] ?? CrossDockRecord::STATUS_PENDING),
            'notes' => $data['notes'] ?? null,
            'created_by' => $userId,
        ]);
    }

    public function completeCrossDock(CrossDockRecord $record): CrossDockRecord
    {
        $record->status = CrossDockRecord::STATUS_COMPLETED;
        $record->completed_at = now();
        $record->save();

        return $record->refresh();
    }

    /**
     * Create a count session, snapshotting expected quantities from the stock
     * master. Explicit `items` restrict the sheet; otherwise every stock master
     * for the branch (optionally filtered by ABC class) is included.
     *
     * @param  array<string, mixed>  $data
     */
    public function createStockCount(array $data, ?int $userId = null): StockCount
    {
        return DB::connection('company')->transaction(function () use ($data, $userId): StockCount {
            $count = StockCount::query()->create([
                'count_number' => $this->nextCountNumber(),
                'branch_id' => isset($data['branch_id']) ? (int) $data['branch_id'] : null,
                'location_id' => isset($data['location_id']) ? (int) $data['location_id'] : null,
                'abc_class' => $data['abc_class'] ?? null,
                'blind' => (bool) ($data['blind'] ?? true),
                'status' => StockCount::STATUS_DRAFT,
                'count_date' => $data['count_date'] ?? now()->toDateString(),
                'notes' => $data['notes'] ?? null,
                'created_by' => $userId,
            ]);

            $items = is_array($data['items'] ?? null) ? $data['items'] : [];

            if ($items === []) {
                $items = $this->snapshotItems($count);
            }

            foreach ($items as $item) {
                $itemId = (int) $item['item_id'];
                $variantId = isset($item['item_variant_id']) ? (int) $item['item_variant_id'] : null;
                $unitId = isset($item['item_unit_id']) ? (int) $item['item_unit_id'] : null;
                $locationId = isset($item['location_id'])
                    ? (int) $item['location_id']
                    : ($count->location_id);

                $master = $this->master($itemId, $variantId, $unitId, $count->branch_id);

                $count->lines()->create([
                    'item_id' => $itemId,
                    'item_variant_id' => $variantId,
                    'item_unit_id' => $unitId ?? ($master?->item_unit_id),
                    'location_id' => $locationId,
                    'expected_quantity' => isset($item['expected_quantity'])
                        ? (float) $item['expected_quantity']
                        : (float) ($master?->current_quantity ?? 0),
                    'unit_cost' => (int) ($master?->average_cost ?? 0),
                ]);
            }

            return $count->load('lines');
        });
    }

    /**
     * Enter a counted quantity. Expected is refilled from the master for items
     * not already on the sheet.
     *
     * @param  array<string, mixed>  $line
     */
    public function recordCountLine(StockCount $count, array $line): StockCountLine
    {
        if ($count->isLocked()) {
            throw ValidationException::withMessages([
                'status' => ["Cannot count a {$count->status} stock count."],
            ]);
        }

        return DB::connection('company')->transaction(function () use ($count, $line): StockCountLine {
            $itemId = (int) $line['item_id'];
            $variantId = isset($line['item_variant_id']) ? (int) $line['item_variant_id'] : null;
            $unitId = isset($line['item_unit_id']) ? (int) $line['item_unit_id'] : null;
            $locationId = isset($line['location_id'])
                ? (int) $line['location_id']
                : $count->location_id;

            $row = $count->lines()
                ->where('item_id', $itemId)
                ->where('item_variant_id', $variantId)
                ->where(function ($query) use ($unitId): void {
                    $unitId === null ? $query->whereNull('item_unit_id') : $query->where('item_unit_id', $unitId);
                })
                ->first();

            $master = $this->master($itemId, $variantId, $unitId, $count->branch_id);

            if ($row === null) {
                $row = $count->lines()->create([
                    'item_id' => $itemId,
                    'item_variant_id' => $variantId,
                    'item_unit_id' => $unitId ?? ($master?->item_unit_id),
                    'location_id' => $locationId,
                    'expected_quantity' => (float) ($master?->current_quantity ?? 0),
                    'unit_cost' => (int) ($master?->average_cost ?? 0),
                ]);
            }

            $counted = (float) $line['counted_quantity'];
            $row->counted_quantity = $counted;
            $row->variance_quantity = $counted - (float) $row->expected_quantity;
            $row->reason_id = isset($line['reason_id']) ? (int) $line['reason_id'] : $row->reason_id;
            $row->notes = $line['notes'] ?? $row->notes;
            $row->counted_at = now();
            $row->save();

            if ($count->status === StockCount::STATUS_DRAFT) {
                $count->status = StockCount::STATUS_COUNTING;
                $count->save();
            }

            return $row->refresh();
        });
    }

    /**
     * Approve a count: post one adjustment movement per variance line through
     * StockMovementService, idempotent by count line (reference_type
     * `wh_stock_count`, reference_id = line id), then lock the session.
     */
    public function approveStockCount(StockCount $count, ?int $userId = null): StockCount
    {
        if ($count->status === StockCount::STATUS_APPROVED) {
            return $count;
        }

        if ($count->isLocked()) {
            throw ValidationException::withMessages([
                'status' => ["Cannot approve a {$count->status} stock count."],
            ]);
        }

        return DB::connection('company')->transaction(function () use ($count, $userId): StockCount {
            $fiscalYearId = config('tenant.fiscal_year_id')
                ?: FiscalYear::query()->where('is_active', true)->orderByDesc('id')->value('id');

            foreach ($count->lines()->get() as $line) {
                if ($line->counted_quantity === null || $line->stock_transaction_id !== null) {
                    continue;
                }

                $variance = $line->variance_quantity !== null
                    ? (float) $line->variance_quantity
                    : (float) $line->counted_quantity - (float) $line->expected_quantity;

                if (abs($variance) <= StockMovementService::QUANTITY_TOLERANCE) {
                    continue;
                }

                $movement = $variance > 0 ? 'adjustment_up' : 'adjustment_down';

                $transaction = $this->stockMovement->postMovement([
                    'item_id' => $line->item_id,
                    'item_variant_id' => $line->item_variant_id,
                    'item_unit_id' => $line->item_unit_id,
                    'branch_id' => $count->branch_id,
                    'fiscal_year_id' => $fiscalYearId,
                    'type_code' => $movement,
                    'quantity' => abs($variance),
                    'unit_cost' => (int) $line->unit_cost,
                    'reference_type' => 'wh_stock_count',
                    'reference_id' => $line->id,
                    'reference_number' => $count->count_number,
                    'narration' => 'Cycle count adjustment',
                    'idempotency_key' => 'wh_stock_count:'.$line->id,
                    'created_by' => $userId,
                ]);

                $line->stock_transaction_id = $transaction->id;
                $line->save();
            }

            $count->status = StockCount::STATUS_APPROVED;
            $count->approved_by = $userId;
            $count->approved_at = now();
            $count->save();

            return $count->refresh()->load('lines');
        });
    }

    public function rejectStockCount(StockCount $count, ?string $reason = null): StockCount
    {
        if ($count->isLocked()) {
            throw ValidationException::withMessages([
                'status' => ["Cannot reject a {$count->status} stock count."],
            ]);
        }

        $count->status = StockCount::STATUS_REJECTED;
        $count->rejected_reason = $reason;
        $count->save();

        return $count->refresh()->load('lines');
    }

    /**
     * ABC classification by stock value (Pareto 70/20/10). Read-only — it sizes
     * cycle counts, it never changes stock.
     *
     * @return array<int, array<string, mixed>>
     */
    public function abcClassification(?int $branchId = null): array
    {
        $rows = DB::connection('company')->table('stock_masters')
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->orderByDesc(DB::raw('current_quantity * average_cost'))
            ->get(['item_id', 'item_variant_id', 'current_quantity', 'average_cost'])
            ->all();

        $total = 0.0;

        foreach ($rows as $row) {
            $total += (float) $row->current_quantity * (int) $row->average_cost;
        }

        $classified = [];
        $cumulative = 0.0;

        foreach ($rows as $row) {
            $value = (float) $row->current_quantity * (int) $row->average_cost;

            // Classify by the cumulative share BEFORE this item, so the item
            // that crosses the 70% boundary is still an A (Pareto ordering).
            $before = $cumulative;
            $cumulative += $value;
            $share = $total > 0 ? $cumulative / $total : 0.0;

            $classified[] = [
                'item_id' => (int) $row->item_id,
                'item_variant_id' => $row->item_variant_id !== null ? (int) $row->item_variant_id : null,
                'value' => (int) round($value),
                'cumulative_share' => round($share, 4),
                'abc_class' => $before < 0.7 ? 'A' : ($before < 0.9 ? 'B' : 'C'),
            ];
        }

        return $classified;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function reservationLines(string $referenceType, int $referenceId): array
    {
        return DB::connection('company')->table('stock_reservations')
            ->where('status', 'active')
            ->where('reference_type', $referenceType)
            ->where('reference_id', $referenceId)
            ->get()
            ->map(fn ($row): array => [
                'item_id' => (int) $row->item_id,
                'item_variant_id' => $row->item_variant_id !== null ? (int) $row->item_variant_id : null,
                'item_unit_id' => $row->item_unit_id !== null ? (int) $row->item_unit_id : null,
                'stock_reservation_id' => (int) $row->id,
                'quantity' => (float) $row->quantity,
            ])
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function snapshotItems(StockCount $count): array
    {
        $query = DB::connection('company')->table('stock_masters');

        if ($count->branch_id !== null) {
            $query->where('branch_id', $count->branch_id);
        }

        $masters = $query->get(['item_id', 'item_variant_id', 'item_unit_id', 'current_quantity'])->all();

        $items = array_map(fn ($row): array => [
            'item_id' => (int) $row->item_id,
            'item_variant_id' => $row->item_variant_id !== null ? (int) $row->item_variant_id : null,
            'item_unit_id' => $row->item_unit_id !== null ? (int) $row->item_unit_id : null,
            'location_id' => $count->location_id,
            'expected_quantity' => (float) $row->current_quantity,
        ], $masters);

        if ($count->abc_class === null) {
            return $items;
        }

        $classes = [];

        foreach ($this->abcClassification($count->branch_id) as $row) {
            $classes[$row['item_id'].':'.($row['item_variant_id'] ?? 0)] = $row['abc_class'];
        }

        return array_values(array_filter($items, function (array $item) use ($classes, $count): bool {
            $key = $item['item_id'].':'.($item['item_variant_id'] ?? 0);

            return ($classes[$key] ?? 'C') === $count->abc_class;
        }));
    }

    private function master(int $itemId, ?int $variantId, ?int $unitId, ?int $branchId): ?object
    {
        return DB::connection('company')->table('stock_masters')
            ->where('item_id', $itemId)
            ->where('item_variant_id', $variantId)
            ->when($unitId !== null, fn ($query) => $query->where('item_unit_id', $unitId))
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->first();
    }

    private function itemGroupId(?int $itemId): ?int
    {
        if ($itemId === null) {
            return null;
        }

        $groupId = DB::connection('company')->table('items')->where('id', $itemId)->value('item_group_id');

        return $groupId !== null ? (int) $groupId : null;
    }

    private function nextWaveNumber(): string
    {
        return 'PW-'.now()->format('Ymd').'-'.strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
    }

    private function nextCountNumber(): string
    {
        return 'SC-'.now()->format('Ymd').'-'.strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
    }
}
