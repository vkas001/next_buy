<?php

declare(strict_types=1);

namespace Ibiz\Modules\Bar\Services;

use Ibiz\Modules\Bar\Models\BarOrder;
use Ibiz\Modules\Bar\Models\BarOrderLine;
use Ibiz\Modules\Bar\Models\BarTab;
use Ibiz\Modules\Bar\Models\BarTable;
use Ibiz\Modules\Masters\Services\DocumentNumberService;
use Ibiz\Modules\Masters\Support\MoneyPrecision;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Bar tab / order lifecycle.
 *
 * A tab is opened for a table or a walk-in guest; orders are placed against the
 * tab and accumulate lines. All money is integer minor units and totals are
 * always recomputed server-side from the lines — the client never asserts a
 * total. Every write runs inside a transaction.
 */
class BarService
{
    public function __construct(private readonly DocumentNumberService $numbering) {}

    /**
     * Open a tab for a table or a guest.
     *
     * @param  array<string, mixed>  $data
     */
    public function openTab(array $data): BarTab
    {
        return DB::transaction(function () use ($data): BarTab {
            $tableId = isset($data['table_id']) && $data['table_id'] !== null
                ? (int) $data['table_id']
                : null;

            if ($tableId !== null) {
                $alreadyOpen = BarTab::query()
                    ->where('table_id', $tableId)
                    ->where('status', BarTab::STATUS_OPEN)
                    ->exists();

                if ($alreadyOpen) {
                    throw ValidationException::withMessages([
                        'table_id' => ['This table already has an open tab.'],
                    ]);
                }
            }

            $tab = BarTab::query()->create([
                'table_id' => $tableId,
                'name' => (string) $data['name'],
                'opened_at' => now(),
                'status' => BarTab::STATUS_OPEN,
                'terminal_id' => $data['terminal_id'] ?? null,
                'reservation_id' => $data['reservation_id'] ?? null,
                'total_minor' => 0,
            ]);

            if ($tableId !== null) {
                BarTable::query()->whereKey($tableId)->update(['status' => BarTable::STATUS_OCCUPIED]);
            }

            return $tab;
        });
    }

    /**
     * Create an order on an open tab.
     *
     * @param  array<string, mixed>  $data
     */
    public function createOrder(BarTab $tab, array $data): BarOrder
    {
        return DB::transaction(function () use ($tab, $data): BarOrder {
            if (! $tab->isOpen()) {
                throw ValidationException::withMessages([
                    'tab_id' => ['The tab is not open.'],
                ]);
            }

            return BarOrder::query()->create([
                'tab_id' => $tab->id,
                'order_no' => $this->numbering->allocate([
                    'numbering_type_key' => 'bar.order',
                    'document_type' => 'bar_order',
                ]),
                'type' => $data['type'] ?? BarOrder::TYPE_DINE_IN,
                'terminal_id' => $data['terminal_id'] ?? $tab->terminal_id,
                'status' => BarOrder::STATUS_OPEN,
                'total_minor' => 0,
            ]);
        });
    }

    /**
     * Append a line to an open order and recompute the order total.
     *
     * @param  array<string, mixed>  $data
     */
    public function addLine(BarOrder $order, array $data): BarOrderLine
    {
        return DB::transaction(function () use ($order, $data): BarOrderLine {
            if (! $order->isOpen()) {
                throw ValidationException::withMessages([
                    'order_id' => ['Lines can only be added to an open order.'],
                ]);
            }

            $quantity = (string) ($data['quantity'] ?? '1');
            $unitPrice = (int) ($data['unit_price_minor'] ?? 0);

            $line = BarOrderLine::query()->create([
                'order_id' => $order->id,
                'item_id' => $data['item_id'] ?? null,
                'description' => $data['description'] ?? null,
                'quantity' => $quantity,
                'unit_price_minor' => $unitPrice,
                'amount_minor' => MoneyPrecision::multiplyByQuantity($unitPrice, $quantity),
            ]);

            $this->recomputeOrderTotal($order);

            return $line;
        });
    }

    /**
     * Remove a line from an open order and recompute the order total.
     */
    public function removeLine(BarOrder $order, BarOrderLine $line): void
    {
        DB::transaction(function () use ($order, $line): void {
            if (! $order->isOpen()) {
                throw ValidationException::withMessages([
                    'order_id' => ['Lines can only be removed from an open order.'],
                ]);
            }

            $line->delete();
            $this->recomputeOrderTotal($order);
        });
    }

    /**
     * Complete an order: recompute its total from the lines and roll the tab
     * total up from its orders. Idempotent for an already-completed order.
     */
    public function completeOrder(BarOrder $order): BarOrder
    {
        return DB::transaction(function () use ($order): BarOrder {
            if ($order->status === BarOrder::STATUS_CANCELLED) {
                throw ValidationException::withMessages([
                    'status' => ['A cancelled order cannot be completed.'],
                ]);
            }

            if ($order->status === BarOrder::STATUS_COMPLETED) {
                return $order;
            }

            $this->recomputeOrderTotal($order);
            $order->update(['status' => BarOrder::STATUS_COMPLETED]);

            if ($order->tab_id !== null) {
                $tab = BarTab::query()->find($order->tab_id);
                if ($tab !== null) {
                    $this->rollUpTabTotal($tab);
                }
            }

            return $order->refresh();
        });
    }

    /**
     * Close a tab, freeing its table. Idempotent.
     */
    public function closeTab(BarTab $tab): BarTab
    {
        return DB::transaction(function () use ($tab): BarTab {
            if ($tab->status === BarTab::STATUS_CLOSED) {
                return $tab;
            }

            $tab->update([
                'status' => BarTab::STATUS_CLOSED,
                'closed_at' => now(),
            ]);

            if ($tab->table_id !== null) {
                BarTable::query()->whereKey($tab->table_id)->update(['status' => BarTable::STATUS_FREE]);
            }

            return $tab->refresh();
        });
    }

    /**
     * Recompute an order's total from its lines (server-authoritative).
     */
    public function recomputeOrderTotal(BarOrder $order): int
    {
        $total = (int) BarOrderLine::query()
            ->where('order_id', $order->id)
            ->sum('amount_minor');

        $order->update(['total_minor' => $total]);

        return $total;
    }

    /**
     * Roll a tab's total up from its non-cancelled orders.
     */
    private function rollUpTabTotal(BarTab $tab): int
    {
        $total = (int) BarOrder::query()
            ->where('tab_id', $tab->id)
            ->where('status', '!=', BarOrder::STATUS_CANCELLED)
            ->sum('total_minor');

        $tab->update(['total_minor' => $total]);

        return $total;
    }
}
