<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Services;

use Ibiz\Modules\Masters\Support\MoneyPrecision;
use Ibiz\Modules\Purchase\Models\PurchaseBill;
use Ibiz\Modules\Purchase\Models\PurchaseBillItem;
use Ibiz\Modules\Purchase\Support\PurchaseNumberAllocator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owns the Purchase Bill CRUD/lifecycle and server-authoritative totals.
 *
 * Design §3.3 (v2-purchase-design.md): server recomputes every line and header
 * total — client supplied totals are rejected by the Form Requests. Money is
 * integer minor units (skill R58). The money path (preview → lock → post,
 * stock, vouchers, returns) lives in {@see PurchaseBillPostingService}.
 */
final class PurchaseBillService
{
    public const SOURCE_TYPE = 'purchase_bill';

    public const STOCK_REFERENCE_TYPE = 'purchase_bill';

    public const GRN_STOCK_REFERENCE_TYPE = 'good_receipt_note';

    public const GRN_VOUCHER_SOURCE_TYPE = 'good_receipt_note';

    public function __construct(
        protected PurchaseNumberAllocator $numberAllocator,
    ) {}

    /**
     * Create a draft purchase bill from validated input, recomputing all totals.
     *
     * @param  array<string, mixed>  $data
     */
    public function store(array $data): PurchaseBill
    {
        return DB::connection('company')->transaction(function () use ($data): PurchaseBill {
            $items = array_values((array) ($data['items'] ?? []));
            $sundries = array_values((array) ($data['sundries'] ?? []));
            $totals = $this->computeTotals($items, $sundries);

            $bill = new PurchaseBill;
            $bill->fill([
                'fiscal_year_id' => $data['fiscal_year_id'],
                'supplier_account_id' => $data['supplier_account_id'],
                'purchase_type_id' => $data['purchase_type_id'] ?? null,
                'supplier_bill_no' => $data['supplier_bill_no'] ?? null,
                'bill_date' => $data['bill_date'],
                'due_date' => $data['due_date'] ?? null,
                'status' => 'draft',
                'source_type' => $data['source_type'] ?? $this->deriveSourceType($items),
                'source_id' => $data['source_id'] ?? $this->deriveSourceId($items),
                'notes' => $data['notes'] ?? null,
                'paid_amount' => 0,
                'balance_amount' => $totals['grand_total'],
            ] + $totals);

            $bill->created_by = $this->actorId();
            $bill->bill_no = $this->numberAllocator->allocate(
                'purchase.bill',
                'PB',
                'purchase_bill',
                PurchaseBill::class,
                $bill->fiscal_year_id,
                'bill_no'
            );
            $bill->save();

            $this->replaceItems($bill, $items);
            $this->replaceSundries($bill, $sundries);

            return $this->loadBill($bill);
        });
    }

    /**
     * Replace a draft bill's editable content. Posted/cancelled bills are immutable.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(PurchaseBill $bill, array $data): PurchaseBill
    {
        return DB::connection('company')->transaction(function () use ($bill, $data): PurchaseBill {
            $locked = $this->lockBill($bill);
            $this->assertDraft($locked);

            $attributes = [
                'fiscal_year_id' => $data['fiscal_year_id'] ?? $locked->fiscal_year_id,
                'supplier_account_id' => $data['supplier_account_id'] ?? $locked->supplier_account_id,
                'purchase_type_id' => array_key_exists('purchase_type_id', $data)
                    ? $data['purchase_type_id']
                    : $locked->purchase_type_id,
                'supplier_bill_no' => array_key_exists('supplier_bill_no', $data)
                    ? $data['supplier_bill_no']
                    : $locked->supplier_bill_no,
                'bill_date' => $data['bill_date'] ?? $locked->bill_date,
                'due_date' => array_key_exists('due_date', $data) ? $data['due_date'] : $locked->due_date,
                'notes' => array_key_exists('notes', $data) ? $data['notes'] : $locked->notes,
                'source_type' => array_key_exists('source_type', $data) ? $data['source_type'] : $locked->source_type,
                'source_id' => array_key_exists('source_id', $data) ? $data['source_id'] : $locked->source_id,
            ];

            $items = array_key_exists('items', $data)
                ? array_values((array) $data['items'])
                : $locked->items()->get()->map(fn (PurchaseBillItem $item): array => $item->toArray())->all();

            $sundries = array_key_exists('sundries', $data)
                ? array_values((array) $data['sundries'])
                : $this->sundryRows($locked);

            $totals = $this->computeTotals($items, $sundries);

            $locked->fill($attributes + $totals);
            $locked->balance_amount = $totals['grand_total'];
            $locked->save();

            if (array_key_exists('items', $data)) {
                $this->replaceItems($locked, $items);
            }

            if (array_key_exists('sundries', $data)) {
                $this->replaceSundries($locked, $sundries);
            }

            return $this->loadBill($locked);
        });
    }

    /**
     * Discard a draft bill. Posted bills are immutable (reversal is via debit note).
     */
    public function destroy(PurchaseBill $bill): void
    {
        DB::connection('company')->transaction(function () use ($bill): void {
            $locked = $this->lockBill($bill);

            if ($locked->status === 'posted') {
                abort(409, 'Posted purchase bills are immutable; reverse them with a debit note.');
            }

            if ($locked->status === 'cancelled') {
                $locked->items()->delete();
                $locked->billSundries()->delete();
                $locked->delete();

                return;
            }

            $locked->items()->delete();
            $locked->billSundries()->delete();
            $locked->delete();
        });
    }

    /**
     * Cancel a pre-post draft only.
     */
    public function cancel(PurchaseBill $bill): PurchaseBill
    {
        return DB::connection('company')->transaction(function () use ($bill): PurchaseBill {
            $locked = $this->lockBill($bill);

            if ($locked->status === 'posted') {
                abort(409, 'Posted purchase bills cannot be cancelled; reverse them with a debit note.');
            }

            if ($locked->status === 'cancelled') {
                return $this->loadBill($locked);
            }

            $locked->status = 'cancelled';
            $locked->cancelled_by = $this->actorId();
            $locked->cancelled_at = now();
            $locked->save();

            return $this->loadBill($locked);
        });
    }

    /**
     * Billed lines with their remaining returnable quantity.
     *
     * @return array<int, array<string, mixed>>
     */
    public function returnableLines(PurchaseBill $bill): array
    {
        $bill = $this->loadBill($bill);

        $returned = [];

        if (Schema::connection('company')->hasTable('purchase_return_items')) {
            $returned = DB::connection('company')->table('purchase_return_items')
                ->whereIn('purchase_bill_item_id', $bill->items->pluck('id')->all())
                ->groupBy('purchase_bill_item_id')
                ->selectRaw('purchase_bill_item_id, SUM(quantity) as returned_quantity')
                ->pluck('returned_quantity', 'purchase_bill_item_id')
                ->all();
        }

        return $bill->items->map(function (PurchaseBillItem $item) use ($returned): array {
            $quantity = (float) $item->quantity;
            $returnedQuantity = (float) ($returned[$item->id] ?? 0);
            $returnable = max($quantity - $returnedQuantity, 0);

            return [
                'id' => (int) $item->id,
                'purchase_bill_id' => (int) $item->purchase_bill_id,
                'purchase_bill_item_id' => (int) $item->id,
                'item_id' => (int) $item->item_id,
                'item_variant_id' => $item->item_variant_id !== null ? (int) $item->item_variant_id : null,
                'item_unit_id' => $item->item_unit_id !== null ? (int) $item->item_unit_id : null,
                'quantity' => $quantity,
                'quantity_billed' => $quantity,
                'quantity_returned' => $returnedQuantity,
                'returnable_quantity' => $returnable,
                'quantity_returnable' => $returnable,
                'rate' => (int) $item->rate,
                'discount_amount' => (int) $item->discount_amount,
                'tax_amount' => (int) $item->tax_amount,
                'line_total' => (int) $item->line_total,
            ];
        })->all();
    }

    /**
     * Server-authoritative recomputation of line and header totals.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<int, array<string, mixed>>  $sundries
     * @return array{subtotal: int, discount_total: int, tax_total: int, sundry_total: int, grand_total: int, lines: array<int, int>}
     */
    public function computeTotals(array $items, array $sundries = []): array
    {
        $subtotal = 0;
        $discountTotal = 0;
        $taxTotal = 0;
        $lines = [];

        foreach ($items as $index => $item) {
            $quantity = (float) ($item['quantity'] ?? 0);
            $rate = (int) ($item['rate'] ?? 0);
            $discount = (int) ($item['discount_amount'] ?? 0);
            $tax = (int) ($item['tax_amount'] ?? 0);

            $gross = MoneyPrecision::multiplyByQuantity($rate, $quantity);
            $lineTotal = $gross - $discount + $tax;

            $subtotal += $gross;
            $discountTotal += $discount;
            $taxTotal += $tax;
            $lines[$index] = $lineTotal;
        }

        $sundryTotal = 0;

        foreach ($sundries as $sundry) {
            $amount = (int) ($sundry['amount'] ?? 0);
            $nature = strtolower((string) ($sundry['nature'] ?? 'addition'));
            $sundryTotal += $nature === 'deduction' ? -$amount : $amount;
        }

        return [
            'subtotal' => $subtotal,
            'discount_total' => $discountTotal,
            'tax_total' => $taxTotal,
            'sundry_total' => $sundryTotal,
            'grand_total' => $subtotal - $discountTotal + $taxTotal + $sundryTotal,
            'lines' => $lines,
        ];
    }

    private function assertDraft(PurchaseBill $bill): void
    {
        if ($bill->status !== 'draft') {
            abort(409, 'Only draft purchase bills can be edited.');
        }
    }

    public function lockBill(PurchaseBill $bill): PurchaseBill
    {
        return PurchaseBill::query()->whereKey($bill->getKey())->lockForUpdate()->firstOrFail();
    }

    public function loadBill(PurchaseBill $bill): PurchaseBill
    {
        return $bill->fresh([
            'items.item',
            'items.itemVariant',
            'items.itemUnit',
            'purchaseType',
            'billSundries.billSundryType',
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function replaceItems(PurchaseBill $bill, array $items): void
    {
        $bill->items()->delete();
        $totals = $this->computeTotals($items);
        $now = now();
        $rows = [];

        foreach ($items as $index => $item) {
            $rows[] = [
                'purchase_bill_id' => (int) $bill->id,
                'purchase_order_id' => $item['purchase_order_id'] ?? null,
                'purchase_order_item_id' => $item['purchase_order_item_id'] ?? null,
                'good_receipt_note_id' => $item['good_receipt_note_id'] ?? null,
                'good_receipt_item_id' => $item['good_receipt_item_id'] ?? null,
                'item_id' => $item['item_id'],
                'item_variant_id' => $item['item_variant_id'] ?? null,
                'item_unit_id' => $item['item_unit_id'] ?? null,
                'quantity' => $item['quantity'],
                'rate' => (int) $item['rate'],
                'discount_amount' => (int) ($item['discount_amount'] ?? 0),
                'tax_amount' => (int) ($item['tax_amount'] ?? 0),
                'line_total' => $totals['lines'][$index] ?? 0,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rows !== []) {
            $bill->items()->insert($rows);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $sundries
     */
    private function replaceSundries(PurchaseBill $bill, array $sundries): void
    {
        $bill->billSundries()->delete();
        $now = now();
        $rows = [];

        foreach ($sundries as $index => $sundry) {
            $rows[] = [
                'purchase_bill_id' => (int) $bill->id,
                'bill_sundry_type_id' => $sundry['bill_sundry_type_id'] ?? null,
                'label' => (string) ($sundry['label'] ?? 'Sundry'),
                'calc_type' => $sundry['calc_type'] ?? 'flat',
                'apply_on' => $sundry['apply_on'] ?? 'taxable_amount',
                'nature' => $sundry['nature'] ?? 'addition',
                'rate' => $sundry['rate'] ?? null,
                'amount' => (int) ($sundry['amount'] ?? 0),
                'affects_tax_summary' => (bool) ($sundry['affects_tax_summary'] ?? false),
                'sort_order' => (int) ($sundry['sort_order'] ?? $index),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rows !== []) {
            $bill->billSundries()->insert($rows);
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function sundryRows(PurchaseBill $bill): array
    {
        return $bill->billSundries->map(fn ($sundry): array => [
            'amount' => $sundry->amount,
            'nature' => $sundry->nature,
        ])->all();
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function deriveSourceType(array $items): string
    {
        foreach ($items as $item) {
            if (! empty($item['good_receipt_note_id']) || ! empty($item['good_receipt_item_id'])) {
                return self::GRN_STOCK_REFERENCE_TYPE;
            }
        }

        return 'direct_bill';
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function deriveSourceId(array $items): ?int
    {
        foreach ($items as $item) {
            if (! empty($item['good_receipt_note_id'])) {
                return (int) $item['good_receipt_note_id'];
            }
        }

        return null;
    }

    public function actorId(): ?int
    {
        $id = Auth::guard('api')->id() ?? Auth::id();

        return $id !== null ? (int) $id : null;
    }
}
