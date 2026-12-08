<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Services;

use App\Services\Accounting\VoucherPostingService;
use Ibiz\Modules\Accounting\Models\Voucher\Voucher;
use Ibiz\Modules\Accounting\Models\Voucher\VoucherType;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Services\StockMovementService;
use Ibiz\Modules\Masters\Support\MoneyPrecision;
use Ibiz\Modules\Sales\Models\SalesDocument;
use Ibiz\Modules\Sales\Models\SalesDocumentItem;
use Ibiz\Modules\Sales\Models\SalesDocumentType;
use Ibiz\Modules\Sales\Support\SalesAccountResolver;
use Ibiz\Modules\Sales\Support\SalesNumberAllocator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Owns sales returns / credit notes (v2-sales-design.md §8, skill R3/R4).
 *
 * A return is a posted child document (`parent_document_id`) that, in one
 * transaction, restores stock IN (`sale_return_in`) at the ORIGINAL per-line
 * `unit_cost` snapshot captured when the parent was posted, posts a balanced
 * reversal voucher (DR revenue reversal + DR output VAT reversal / CR customer
 * receivable) and increments the parent line's `quantity_returned`.
 *
 * The over-return guard keys on `sales_document_item_id` (never `item_id`) and
 * caps each line at `quantity − quantity_returned`. VAT/discount reverse
 * proportionally against the original line base.
 */
final class SalesReturnService
{
    public const SOURCE_TYPE = 'sales_document_return';

    public const STOCK_REFERENCE_TYPE = 'sales_document_return';

    private const NUMBER_PREFIX = 'CN';

    private const DEFAULT_SERIES = 'credit_note';

    private const QTY_TOLERANCE = 0.0005;

    public function __construct(
        protected VoucherPostingService $voucherPosting,
        protected StockMovementService $stockMovement,
        protected SalesAccountResolver $accountResolver,
        protected SalesNumberAllocator $numberAllocator,
    ) {}

    /**
     * Posted lines with their remaining returnable quantity.
     *
     * @return array<int, array<string, mixed>>
     */
    public function returnableLines(SalesDocument $document): array
    {
        $document = $document->fresh(['items.item']) ?? $document;

        return $document->items->map(function (SalesDocumentItem $item): array {
            $quantity = (float) $item->quantity;
            $returned = (float) $item->quantity_returned;

            return [
                'sales_document_item_id' => (int) $item->id,
                'id' => (int) $item->id,
                'item_id' => (int) $item->item_id,
                'item_name' => $item->item?->name,
                'item_unit_id' => $item->item_unit_id !== null ? (int) $item->item_unit_id : null,
                'unit_price' => (int) $item->unit_price,
                'tax_percent' => (float) $item->tax_percent,
                'quantity' => $quantity,
                'quantity_returned' => $returned,
                'returnable_quantity' => max($quantity - $returned, 0.0),
                'unit_cost' => (int) $item->unit_cost,
            ];
        })->all();
    }

    /**
     * Create and post a credit note for the requested parent lines.
     *
     * @param  array<int, array<string, mixed>>  $items  [{sales_document_item_id, quantity}, ...]
     * @param  array<string, mixed>  $header
     */
    public function createReturn(SalesDocument $document, array $items, array $header, int $actorId): SalesDocument
    {
        return $this->transaction(function () use ($document, $items, $header, $actorId): SalesDocument {
            $parent = $this->lock($document);

            if ($parent->document_status !== 'posted') {
                abort(422, 'Only a posted sales document can be returned.');
            }

            $parent->load('items.item');

            $parentItems = $parent->items->keyBy('id');
            $requested = $this->validateReturnLines($parentItems, $items);

            $creditNote = $this->createCreditNote($parent, $header, $actorId);
            $lineNo = 1;

            foreach ($requested as $lineId => $quantity) {
                $line = $parentItems->get($lineId);

                if ($line === null) {
                    continue;
                }

                $this->createReturnLine($creditNote, $line, $quantity, $lineNo++);
            }

            $this->recalculateTotals($creditNote);

            $this->postReturnStock($creditNote, $parent, $actorId);
            $voucher = $this->postReturnVoucher($creditNote, $parent);

            $creditNote->forceFill([
                'document_status' => 'posted',
                'posted_at' => now(),
                'is_stock_deducted' => true,
                'is_accounting_posted' => true,
                'voucher_id' => (int) $voucher->id,
            ])->save();

            foreach ($requested as $lineId => $quantity) {
                $line = $parentItems->get($lineId);

                if ($line === null) {
                    continue;
                }

                $line->forceFill([
                    'quantity_returned' => (float) $line->quantity_returned + $quantity,
                ])->save();
            }

            return $this->load($creditNote);
        });
    }

    /**
     * Validate the requested lines and cap each at its remaining returnable
     * quantity. Returns the aggregated quantity per parent line id.
     *
     * @param  Collection<int, SalesDocumentItem>  $parentItems
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, float>
     */
    private function validateReturnLines($parentItems, array $items): array
    {
        $requested = [];

        foreach ($items as $row) {
            $lineId = (int) ($row['sales_document_item_id'] ?? $row['id'] ?? 0);
            $line = $parentItems->get($lineId);

            if ($line === null) {
                abort(422, "Return line #{$lineId} does not belong to the source sales document.");
            }

            $quantity = round((float) ($row['quantity'] ?? 0), 3);

            if ($quantity <= 0) {
                abort(422, 'Every return line must have a positive quantity.');
            }

            $requested[$lineId] = ($requested[$lineId] ?? 0.0) + $quantity;

            $returnable = (float) $line->quantity - (float) $line->quantity_returned;

            if ($requested[$lineId] - $returnable > self::QTY_TOLERANCE) {
                abort(422, "Returning {$requested[$lineId]} on line #{$lineId} exceeds the returnable quantity.");
            }
        }

        if ($requested === []) {
            abort(422, 'A sales return needs at least one line.');
        }

        return $requested;
    }

    /**
     * @param  array<string, mixed>  $header
     */
    private function createCreditNote(SalesDocument $parent, array $header, int $actorId): SalesDocument
    {
        $creditNote = new SalesDocument;

        $creditNote->fill([
            'parent_document_id' => (int) $parent->id,
            'sales_document_type_id' => $this->resolveCreditNoteTypeId($parent),
            'fiscal_year_id' => $parent->fiscal_year_id,
            'branch_id' => $parent->branch_id,
            'account_id' => $parent->account_id,
            'customer_id' => $parent->customer_id,
            'sales_person_id' => $parent->sales_person_id,
            'document_status' => 'draft',
            'document_date' => $header['return_date'] ?? $header['document_date'] ?? now()->toDateString(),
            'payment_terms' => $parent->payment_terms,
            'series' => $header['series'] ?? self::DEFAULT_SERIES,
            'reference_no' => $header['reference_no'] ?? $parent->document_number,
            'notes' => $header['notes'] ?? $header['reason'] ?? null,
            'created_by_user_id' => $actorId,
            'currency_id' => $parent->currency_id,
            'currency_code' => $parent->currency_code,
            'amount_factor' => $parent->amount_factor,
            'calculation_scale' => $parent->calculation_scale,
            'posting_scale' => $parent->posting_scale,
            'rounding_method' => $parent->rounding_method,
        ]);

        $creditNote->forceFill([
            'document_number' => $this->numberAllocator->allocate(
                'sales.invoice',
                self::NUMBER_PREFIX,
                (string) ($creditNote->series ?? self::DEFAULT_SERIES),
                SalesDocument::class,
                $creditNote->fiscal_year_id === null ? null : (int) $creditNote->fiscal_year_id,
                'document_number',
            ),
        ]);

        $creditNote->save();

        return $creditNote;
    }

    private function createReturnLine(
        SalesDocument $creditNote,
        SalesDocumentItem $line,
        float $quantity,
        int $lineNo,
    ): void {
        $quantity = round($quantity, 3);
        $originalQuantity = (float) $line->quantity;
        $share = $originalQuantity > 0 ? min($quantity / $originalQuantity, 1.0) : 0.0;

        $subtotal = MoneyPrecision::multiplyByQuantity((int) $line->unit_price, $quantity);
        $discount = (int) round((int) $line->discount_amount * $share);
        $tax = (int) round((int) $line->tax_amount * $share);
        $cess = (int) round((int) $line->cess_amount * $share);

        $creditNote->items()->create([
            'line_no' => $lineNo,
            'item_id' => $line->item_id,
            'item_variant_id' => $line->item_variant_id,
            'item_unit_id' => $line->item_unit_id,
            'stock_batch_id' => $line->stock_batch_id,
            'description' => $line->description,
            'quantity' => $quantity,
            'unit_price' => (int) $line->unit_price,
            'unit_cost' => (int) $line->unit_cost,
            'discount_type' => $line->discount_type,
            'discount_percent' => $line->discount_percent,
            'discount_amount' => $discount,
            'tax_id' => $line->tax_id,
            'tax_percent' => $line->tax_percent,
            'tax_amount' => $tax,
            'cess_percent' => $line->cess_percent,
            'cess_amount' => $cess,
            'net_amount' => $subtotal - $discount + $tax + $cess,
            'quantity_delivered' => $quantity,
            'quantity_invoiced' => $quantity,
            'status' => 'delivered',
        ]);
    }

    private function recalculateTotals(SalesDocument $creditNote): void
    {
        $items = $creditNote->items()->get();

        $subtotal = (int) $items->sum('subtotal');
        $discount = (int) $items->sum('discount_amount');
        $tax = (int) $items->sum('tax_amount');

        $creditNote->forceFill([
            'subtotal' => $subtotal,
            'discount_amount' => $discount,
            'tax_amount' => $tax,
            'total_amount' => $subtotal - $discount + $tax,
        ])->save();
    }

    private function postReturnStock(SalesDocument $creditNote, SalesDocument $parent, int $actorId): void
    {
        $branchId = $parent->branch_id ?? config('tenant.branch_id');
        $fiscalYearId = $parent->fiscal_year_id ?? config('tenant.fiscal_year_id');

        foreach ($creditNote->items()->get() as $item) {
            $quantity = round((float) $item->quantity, 3);

            if ($quantity <= 0) {
                continue;
            }

            $tracksInventory = Item::query()->whereKey($item->item_id)->value('track_inventory');

            if ($tracksInventory === false) {
                continue;
            }

            $this->stockMovement->postMovement([
                'item_id' => $item->item_id,
                'item_variant_id' => $item->item_variant_id,
                'item_unit_id' => $item->item_unit_id,
                'stock_batch_id' => $item->stock_batch_id,
                'branch_id' => $branchId,
                'fiscal_year_id' => $fiscalYearId,
                'type_code' => 'sale_return_in',
                'quantity' => $quantity,
                'unit_cost' => (int) $item->unit_cost,
                'reference_type' => self::STOCK_REFERENCE_TYPE,
                'reference_id' => (int) $creditNote->id,
                'reference_number' => $creditNote->document_number,
                'narration' => 'Sales return '.$creditNote->document_number,
                'transaction_date' => $creditNote->document_date?->format('Y-m-d') ?? now()->toDateString(),
                'created_by' => $actorId,
            ]);
        }
    }

    private function postReturnVoucher(SalesDocument $creditNote, SalesDocument $parent): Voucher
    {
        $customerAccount = $this->accountResolver->resolve(
            $parent->customer_id,
            ['SUNDRY_DEBTORS', 'Sundry Debtors', 'CUSTOMER_LEDGER', 'Customer Ledger', 'Trade Receivables'],
            null,
        );

        if ($customerAccount === null) {
            abort(422, 'No customer receivable account could be resolved for this sales return.');
        }

        $revenueAccount = $this->accountResolver->resolve(
            $parent->account_id,
            ['SALES', 'Sales', 'LOCAL_TAXABLE_SALES', 'Local Taxable Sales', 'SERVICE_SALES', 'Service Sales'],
            'sales%',
        );

        if ($revenueAccount === null) {
            abort(422, 'No sales revenue account could be resolved for this sales return.');
        }

        $total = (int) $creditNote->total_amount;
        $tax = (int) $creditNote->tax_amount;

        $revenueReversal = (int) $creditNote->subtotal
            - (int) $creditNote->discount_amount
            + (int) $creditNote->shipping_charge
            + (int) $creditNote->bill_sundry_amount
            + (int) $creditNote->round_off;

        $vatAccount = $tax > 0 ? $this->accountResolver->resolve(
            null,
            ['OUTPUT_VAT', 'Output VAT', 'OUTPUT_VAT_VAT_PAYABLE', 'Output VAT / VAT Payable', 'VAT Payable to IRD'],
            '%output%vat%',
        ) : null;

        if ($vatAccount === null) {
            $revenueReversal += $tax;
        }

        $entries = [];

        if ($revenueReversal !== 0) {
            $entries[] = [
                'account_id' => $revenueAccount,
                'type' => 'D',
                'amount' => abs($revenueReversal),
                'narration' => 'Sales return',
            ];
        }

        if ($vatAccount !== null && $tax > 0) {
            $entries[] = [
                'account_id' => $vatAccount,
                'type' => 'D',
                'amount' => $tax,
                'narration' => 'Output VAT reversal',
            ];
        }

        if ($total > 0) {
            $entries[] = [
                'account_id' => $customerAccount,
                'type' => 'C',
                'amount' => $total,
                'narration' => 'Customer receivable reversal',
            ];
        }

        if ($entries === []) {
            abort(422, 'The sales return produced no voucher entries.');
        }

        return $this->voucherPosting->post([
            'number' => 'SR-'.str_pad((string) $creditNote->id, 8, '0', STR_PAD_LEFT),
            'date' => $creditNote->document_date?->format('Y-m-d') ?? now()->format('Y-m-d'),
            'voucher_type_id' => (int) $this->resolveVoucherType()->id,
            'narration' => 'Sales return '.$creditNote->document_number,
            'reference' => $creditNote->document_number,
            'source_type' => self::SOURCE_TYPE,
            'source_id' => (int) $creditNote->id,
            'entries' => $entries,
        ]);
    }

    private function resolveCreditNoteTypeId(SalesDocument $parent): ?int
    {
        $type = SalesDocumentType::query()
            ->where(function ($query): void {
                $query->where('code', 'like', '%credit%')
                    ->orWhere('alias', 'like', '%credit%')
                    ->orWhere('name', 'like', '%credit%');
            })
            ->first();

        if ($type !== null) {
            return (int) $type->id;
        }

        return $parent->sales_document_type_id === null ? null : (int) $parent->sales_document_type_id;
    }

    private function resolveVoucherType(): VoucherType
    {
        $type = VoucherType::query()
            ->where(function ($query): void {
                $query->where('code', 'SR')->orWhere('name', 'Sales Return Voucher');
            })
            ->first();

        if ($type !== null) {
            return $type;
        }

        return VoucherType::query()->firstOrCreate(
            ['code' => 'SR'],
            [
                'name' => 'Sales Return Voucher',
                'affects_inventory' => 'no',
                'affects_accounting' => 'yes',
                'is_active' => true,
            ],
        );
    }

    private function lock(SalesDocument $document): SalesDocument
    {
        return SalesDocument::query()
            ->whereKey($document->getKey())
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function load(SalesDocument $document): SalesDocument
    {
        return $document->fresh([
            'items.item',
            'items.unit',
            'customer',
            'salesDocumentType',
            'branch',
            'voucher',
        ]);
    }

    private function transaction(callable $callback): mixed
    {
        return DB::connection('company')->transaction($callback);
    }
}
