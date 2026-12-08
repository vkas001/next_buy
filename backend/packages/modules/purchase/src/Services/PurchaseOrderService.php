<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Services;

use Ibiz\Modules\Masters\Support\MoneyPrecision;
use Ibiz\Modules\Purchase\Models\PurchaseOrder;
use Ibiz\Modules\Purchase\Models\PurchaseOrderItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Purchase order lifecycle + server-authoritative line math.
 *
 * Per v2-purchase-design §3.1 a PO is created draft and submitted as a
 * STATUS-ONLY transition — it never posts stock and never writes a voucher.
 * Stock is received at GRN, liability at bill. Every monetary value is
 * recomputed here from quantity × unit_cost (integer minor units / paisa);
 * client-supplied totals are never trusted (skill D6).
 */
class PurchaseOrderService
{
    /**
     * Relations hydrated on every returned order.
     *
     * @return array<int, string>
     */
    private function relations(): array
    {
        return ['items', 'supplier', 'purchaseType', 'branch'];
    }

    /**
     * Create a draft order and its lines inside one transaction.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<int, array<string, mixed>>  $items
     */
    public function create(array $attributes, array $items, int $createdByUserId): PurchaseOrder
    {
        return $this->transaction(function () use ($attributes, $items, $createdByUserId): PurchaseOrder {
            $attributes['status'] = 'draft';
            $attributes['created_by_user_id'] = $createdByUserId;
            $attributes['po_number'] = $this->generatePoNumber();

            $order = PurchaseOrder::create($attributes);

            $this->replaceItems($order, $items);
            $this->recalculateTotals($order);

            return $order->fresh($this->relations());
        });
    }

    /**
     * Replace a draft order's header + lines inside one transaction.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<int, array<string, mixed>>  $items
     */
    public function update(PurchaseOrder $order, array $attributes, array $items): PurchaseOrder
    {
        return $this->transaction(function () use ($order, $attributes, $items): PurchaseOrder {
            $locked = $this->lock($order);

            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages([
                    'status' => ['Only draft purchase orders can be edited.'],
                ]);
            }

            // po_number / status / creator are server-owned and never client-set.
            unset($attributes['po_number'], $attributes['status'], $attributes['created_by_user_id']);

            $locked->fill($attributes)->save();

            $this->replaceItems($locked, $items);
            $this->recalculateTotals($locked);

            return $locked->fresh($this->relations());
        });
    }

    /**
     * Submit a draft order (draft → submitted). Status-only, row-locked —
     * never posts stock or a voucher (design §3.1).
     */
    public function submit(PurchaseOrder $order): PurchaseOrder
    {
        return $this->transaction(function () use ($order): PurchaseOrder {
            $locked = $this->lock($order);

            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages([
                    'status' => ['Only draft purchase orders can be submitted.'],
                ]);
            }

            $locked->status = 'submitted';
            $locked->save();

            return $locked->fresh($this->relations());
        });
    }

    /**
     * Approve a purchase order (single-level approval, design §15). Row-locked
     * and idempotent: approving an approved order returns it unchanged.
     */
    public function approve(PurchaseOrder $order, ?string $notes = null): PurchaseOrder
    {
        return $this->decide($order, 'approved', $notes);
    }

    /**
     * Reject a purchase order at the approval step. Row-locked and idempotent.
     */
    public function reject(PurchaseOrder $order, ?string $notes = null): PurchaseOrder
    {
        return $this->decide($order, 'rejected', $notes);
    }

    /**
     * @param  'approved'|'rejected'  $decision
     */
    private function decide(PurchaseOrder $order, string $decision, ?string $notes): PurchaseOrder
    {
        return $this->transaction(function () use ($order, $decision, $notes): PurchaseOrder {
            $locked = $this->lock($order);

            if ($locked->status === 'cancelled') {
                throw ValidationException::withMessages([
                    'status' => ['A cancelled purchase order cannot be approved or rejected.'],
                ]);
            }

            if ($locked->approval_status === $decision) {
                return $locked->fresh($this->relations());
            }

            $locked->approval_status = $decision;
            $locked->approved_by_user_id = $this->actorId();
            $locked->approved_at = now();
            $locked->approval_notes = $notes;
            $locked->save();

            return $locked->fresh($this->relations());
        });
    }

    /**
     * Cancel a draft/submitted order that has not received any quantity.
     */
    public function cancel(PurchaseOrder $order): PurchaseOrder
    {
        return $this->transaction(function () use ($order): PurchaseOrder {
            $locked = $this->lock($order);

            if (! in_array($locked->status, ['draft', 'submitted'], true)) {
                throw ValidationException::withMessages([
                    'status' => ['Only draft or submitted purchase orders can be cancelled.'],
                ]);
            }

            $hasReceipts = $locked->items()->where('quantity_received', '>', 0)->exists();

            if ($hasReceipts) {
                throw ValidationException::withMessages([
                    'status' => ['A purchase order with received quantities cannot be cancelled.'],
                ]);
            }

            $locked->status = 'cancelled';
            $locked->save();

            return $locked->fresh($this->relations());
        });
    }

    /**
     * Order lines that still have an open quantity to receive.
     *
     * @return Collection<int, PurchaseOrderItem>
     */
    public function receivableLines(PurchaseOrder $order): Collection
    {
        return $order->items()
            ->whereColumn('quantity_received', '<', 'quantity_ordered')
            ->orderBy('id')
            ->get();
    }

    /**
     * Order lines with received quantity, usable for a GRN-backed return.
     *
     * @return Collection<int, PurchaseOrderItem>
     */
    public function returnableLines(PurchaseOrder $order): Collection
    {
        return $order->items()
            ->where('quantity_received', '>', 0)
            ->orderBy('id')
            ->get();
    }

    /**
     * Persist the line set, recomputing each line's amounts server-side.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    private function replaceItems(PurchaseOrder $order, array $items): void
    {
        // Only drafts reach here, so no posted/GRN-referenced lines can exist.
        $order->items()->delete();

        foreach ($items as $item) {
            $amounts = $this->lineAmounts($item);

            $order->items()->create([
                'item_id' => $item['item_id'],
                'item_unit_id' => $item['item_unit_id'],
                'quantity_ordered' => $item['quantity_ordered'],
                'quantity_received' => 0,
                'unit_cost' => (int) $item['unit_cost'],
                'subtotal' => $amounts['subtotal'],
                'tax_amount' => $amounts['tax_amount'],
                'discount_amount' => $amounts['discount_amount'],
                'total_amount' => $amounts['total_amount'],
                'notes' => $item['notes'] ?? null,
            ]);
        }
    }

    /**
     * Recompute the order header totals from its persisted lines.
     */
    private function recalculateTotals(PurchaseOrder $order): void
    {
        $order->load('items');

        $subtotal = (int) $order->items->sum('subtotal');
        $taxAmount = (int) $order->items->sum('tax_amount');
        $discountAmount = (int) $order->items->sum('discount_amount');
        $shippingCost = (int) ($order->shipping_cost ?? 0);

        $order->forceFill([
            'subtotal' => $subtotal,
            'tax_amount' => $taxAmount,
            'discount_amount' => $discountAmount,
            'total_amount' => $subtotal - $discountAmount + $taxAmount + $shippingCost,
        ])->save();
    }

    /**
     * Integer minor-unit line math.
     *
     * @param  array<string, mixed>  $item
     * @return array{subtotal: int, tax_amount: int, discount_amount: int, total_amount: int}
     */
    private function lineAmounts(array $item): array
    {
        $quantity = (float) $item['quantity_ordered'];
        $unitCost = (int) $item['unit_cost'];
        $discountAmount = (int) ($item['discount_amount'] ?? 0);
        $taxAmount = (int) ($item['tax_amount'] ?? 0);

        $subtotal = MoneyPrecision::multiplyByQuantity($unitCost, $quantity);

        return [
            'subtotal' => $subtotal,
            'tax_amount' => $taxAmount,
            'discount_amount' => $discountAmount,
            'total_amount' => $subtotal - $discountAmount + $taxAmount,
        ];
    }

    /**
     * Row-lock the order through the company connection (R4).
     */
    private function lock(PurchaseOrder $order): PurchaseOrder
    {
        return PurchaseOrder::query()
            ->whereKey($order->getKey())
            ->lockForUpdate()
            ->firstOrFail();
    }

    /**
     * Generate the next per-day order number. Server-owned (client numbers are
     * rejected) and uniqueness-checked against the company database.
     */
    private function generatePoNumber(): string
    {
        $prefix = 'PO-'.now()->format('Ymd').'-';
        // withTrashed(): soft-deleted orders still occupy the unique po_number
        // index, so they must be counted when picking the next sequence.
        $sequence = PurchaseOrder::withTrashed()
            ->where('po_number', 'like', $prefix.'%')
            ->count();

        do {
            $sequence++;
            $number = $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
        } while (PurchaseOrder::withTrashed()->where('po_number', $number)->exists());

        return $number;
    }

    /**
     * Run a callback in a transaction on the order's (company) connection.
     */
    private function transaction(callable $callback): PurchaseOrder
    {
        return DB::connection((new PurchaseOrder)->getConnectionName())->transaction($callback);
    }

    private function actorId(): ?int
    {
        $id = Auth::guard('api')->id() ?? Auth::id();

        return $id !== null ? (int) $id : null;
    }
}
