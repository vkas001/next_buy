<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Services;

use App\Services\Accounting\VoucherPostingService;
use App\Services\Subscription\LimitEnforcer;
use Ibiz\Modules\Accounting\Models\Voucher\VoucherType;
use Ibiz\Modules\Inventory\Models\Stock\StockMaster;
use Ibiz\Modules\Inventory\Services\StockMovementService;
use Ibiz\Modules\Masters\Support\MoneyPrecision;
use Ibiz\Modules\Sales\Models\SalesDocument;
use Ibiz\Modules\Sales\Models\SalesDocumentItem;
use Ibiz\Modules\Sales\Support\SalesAccountResolver;
use Ibiz\Modules\Setup\Models\CompanySetting;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Owns the sales posting pipeline: draft → posted and posted → cancelled.
 *
 * Design §1/§6 (v2-sales-design.md), skill R3/R4: a SINGLE server-side path
 * posts every sales document. It is row-locked (`lockForUpdate`), idempotent
 * (`VoucherPostingService::existingFor`) and runs entirely inside one
 * `company`-connection transaction: stock OUT (`sale_out`) per line, then the
 * balanced ledger voucher (DR customer receivable / CR sales revenue /
 * CR output VAT, plus an optional DR COGS / CR inventory pair).
 *
 * Posted documents are immutable: cancellation never deletes — it posts a
 * reversing voucher and restores stock (`sale_return_in`) at the per-line
 * `unit_cost` snapshot captured at post.
 *
 * Money is integer minor units (paise).
 */
final class SalesPostingService
{
    public const SOURCE_TYPE = 'sales_document';

    public const STOCK_REFERENCE_TYPE = 'sales_document';

    public const CANCELLATION_SOURCE_TYPE = 'sales_document_cancellation';

    public const CANCELLATION_STOCK_REFERENCE_TYPE = 'sales_document_cancellation';

    public function __construct(
        protected VoucherPostingService $voucherPosting,
        protected StockMovementService $stockMovement,
        protected SalesAccountResolver $accountResolver,
    ) {}

    /**
     * Enforce the tenant plan's monthly invoice posting limit (subscription-
     * design §2.3). Counted and locked inside the posting transaction (R4).
     */
    private function assertInvoiceLimit(SalesDocument $document): void
    {
        $tenant = tenant();

        if (! $tenant) {
            return;
        }

        $date = $document->document_date ?? now();

        $posted = SalesDocument::query()
            ->where('document_status', 'posted')
            ->whereYear('document_date', (int) $date->format('Y'))
            ->whereMonth('document_date', (int) $date->format('n'))
            ->lockForUpdate()
            ->count();

        if ($denial = app(LimitEnforcer::class)->denial($tenant, 'max_invoices_per_month', $posted)) {
            throw new HttpResponseException($denial);
        }
    }

    /**
     * Row-locked, idempotent post: draft → posted in one transaction.
     */
    public function post(SalesDocument $document): SalesDocument
    {
        return $this->transaction(function () use ($document): SalesDocument {
            $locked = $this->lock($document);

            if ($locked->document_status === 'cancelled' || $locked->cancelled_at !== null) {
                abort(409, 'Cancelled sales documents cannot be posted.');
            }

            $existing = $this->voucherPosting->existingFor(self::SOURCE_TYPE, (int) $locked->id);

            if ($locked->document_status === 'posted' || (bool) $locked->is_accounting_posted || $existing !== null) {
                return $this->load($locked);
            }

            $this->assertInvoiceLimit($locked);

            $locked->load('items.item');

            if ($locked->items->isEmpty()) {
                abort(422, 'A sales document needs at least one line to post.');
            }

            $customerAccount = $this->resolveCustomerAccount($locked);

            if ($customerAccount === null) {
                abort(422, 'No customer receivable account could be resolved for this sales document.');
            }

            $revenueAccount = $this->resolveRevenueAccount($locked);

            if ($revenueAccount === null) {
                abort(422, 'No sales revenue account could be resolved for this sales document.');
            }

            $costs = $this->postStockOut($locked);

            $entries = $this->buildPostingEntries($locked, $revenueAccount, $customerAccount, $costs);

            if ($entries === []) {
                abort(422, 'The sales document produced no voucher entries.');
            }

            $voucher = $this->voucherPosting->post([
                'number' => 'SV-'.str_pad((string) $locked->id, 8, '0', STR_PAD_LEFT),
                'date' => $locked->document_date?->format('Y-m-d') ?? now()->format('Y-m-d'),
                'voucher_type_id' => (int) $this->resolveVoucherType('SV', 'Sales Voucher')->id,
                'narration' => 'Sales invoice '.$locked->document_number,
                'reference' => $locked->document_number,
                'source_type' => self::SOURCE_TYPE,
                'source_id' => (int) $locked->id,
                'entries' => $entries,
            ]);

            foreach ($locked->items as $item) {
                $item->forceFill([
                    'status' => 'delivered',
                    'quantity_invoiced' => $item->quantity,
                    'quantity_delivered' => $item->quantity,
                ])->save();
            }

            $locked->forceFill([
                'document_status' => 'posted',
                'posted_at' => now(),
                'is_stock_deducted' => true,
                'is_stock_reserved' => false,
                'is_accounting_posted' => true,
                'voucher_id' => (int) $voucher->id,
            ])->save();

            return $this->load($locked);
        });
    }

    /**
     * Row-locked, idempotent cancellation of a posted document: reversal
     * voucher + stock restore at the stored per-line cost. Never deletes.
     */
    public function cancel(SalesDocument $document, ?string $reason = null): SalesDocument
    {
        return $this->transaction(function () use ($document, $reason): SalesDocument {
            $locked = $this->lock($document);

            if ($locked->document_status === 'cancelled' || $locked->cancelled_at !== null) {
                return $this->load($locked);
            }

            if ($locked->document_status !== 'posted') {
                abort(409, 'Only posted sales documents can be cancelled.');
            }

            $existing = $this->voucherPosting->existingFor(self::CANCELLATION_SOURCE_TYPE, (int) $locked->id);

            $locked->load('items.item');

            $customerAccount = $this->resolveCustomerAccount($locked);
            $revenueAccount = $this->resolveRevenueAccount($locked);

            if ($customerAccount === null) {
                abort(422, 'No customer receivable account could be resolved for this sales document.');
            }

            if ($revenueAccount === null) {
                abort(422, 'No sales revenue account could be resolved for this sales document.');
            }

            if ($existing === null) {
                $entries = $this->buildCancellationEntries($locked, $revenueAccount, $customerAccount);

                if ($entries === []) {
                    abort(422, 'The sales document produced no reversal voucher entries.');
                }

                $this->voucherPosting->post([
                    'number' => 'SVX-'.str_pad((string) $locked->id, 8, '0', STR_PAD_LEFT),
                    'date' => now()->format('Y-m-d'),
                    'voucher_type_id' => (int) $this->resolveVoucherType('CN', 'Credit Note')->id,
                    'narration' => 'Cancellation of sales invoice '.$locked->document_number,
                    'reference' => $locked->document_number,
                    'source_type' => self::CANCELLATION_SOURCE_TYPE,
                    'source_id' => (int) $locked->id,
                    'entries' => $entries,
                ]);
            }

            $this->restoreStock($locked);

            foreach ($locked->items as $item) {
                $item->forceFill(['status' => 'cancelled'])->save();
            }

            $locked->forceFill([
                'document_status' => 'cancelled',
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
            ])->save();

            return $this->load($locked);
        });
    }

    /**
     * Post stock OUT for every inventory-tracked line and return the persisted
     * per-line `unit_cost` snapshot keyed by line id.
     *
     * @return array<int, int>
     */
    private function postStockOut(SalesDocument $document): array
    {
        $costs = [];
        $actorId = $this->actorId();
        $branchId = $document->branch_id ?? config('tenant.branch_id');
        $fiscalYearId = $document->fiscal_year_id ?? config('tenant.fiscal_year_id');
        $fifo = CompanySetting::costingMethod() === 'fifo';

        foreach ($document->items as $item) {
            $unitCost = $this->resolveItemCost($document, $item);

            $quantity = round((float) $item->quantity, 3);
            $postsStock = $quantity > 0
                && ! ($item->item !== null && $item->item->track_inventory === false);

            if ($postsStock) {
                $movement = $this->stockMovement->postMovement([
                    'item_id' => $item->item_id,
                    'item_variant_id' => $item->item_variant_id,
                    'item_unit_id' => $item->item_unit_id,
                    'stock_batch_id' => $item->stock_batch_id,
                    'branch_id' => $branchId,
                    'fiscal_year_id' => $fiscalYearId,
                    'type_code' => 'sale_out',
                    'quantity' => $quantity,
                    'unit_cost' => $unitCost,
                    'reference_type' => self::STOCK_REFERENCE_TYPE,
                    'reference_id' => (int) $document->id,
                    'reference_number' => $document->document_number,
                    'narration' => 'Sales invoice '.$document->document_number,
                    'transaction_date' => $document->document_date?->format('Y-m-d') ?? now()->toDateString(),
                    'created_by' => $actorId,
                ]);

                // FIFO: the ledger records the consumed-layer cost; use it for
                // COGS instead of the pre-outbound average.
                if ($fifo && (int) $movement->unit_cost > 0) {
                    $unitCost = (int) $movement->unit_cost;
                }
            }

            $item->forceFill(['unit_cost' => $unitCost])->save();
            $costs[(int) $item->id] = $unitCost;
        }

        return $costs;
    }

    /**
     * Restore stock IN at the stored per-line cost for a cancelled document.
     */
    private function restoreStock(SalesDocument $document): void
    {
        $actorId = $this->actorId();
        $branchId = $document->branch_id ?? config('tenant.branch_id');
        $fiscalYearId = $document->fiscal_year_id ?? config('tenant.fiscal_year_id');

        foreach ($document->items as $item) {
            $quantity = round((float) $item->quantity, 3);

            if ($quantity <= 0) {
                continue;
            }

            if ($item->item !== null && $item->item->track_inventory === false) {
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
                'reference_type' => self::CANCELLATION_STOCK_REFERENCE_TYPE,
                'reference_id' => (int) $document->id,
                'reference_number' => $document->document_number,
                'narration' => 'Cancellation of sales invoice '.$document->document_number,
                'transaction_date' => now()->toDateString(),
                'created_by' => $actorId,
            ]);
        }
    }

    /**
     * Build the balanced posting entries:
     *   DR customer receivable (total)
     *   CR sales revenue        (subtotal − discount + shipping/sundry/round-off)
     *   CR output VAT           (tax_amount; folded into revenue when unmapped)
     *   DR COGS / CR inventory  (Σ qty×cost when both accounts resolve)
     *
     * @param  array<int, int>  $costs
     * @return array<int, array{account_id: int, type: 'D'|'C', amount: int, narration: string}>
     */
    private function buildPostingEntries(
        SalesDocument $document,
        int $revenueAccount,
        int $customerAccount,
        array $costs,
    ): array {
        $total = (int) $document->total_amount;
        $tax = (int) $document->tax_amount;

        $revenueCredit = (int) $document->subtotal
            - (int) $document->discount_amount
            + (int) $document->shipping_charge
            + (int) $document->bill_sundry_amount
            + (int) $document->round_off;

        $vatAccount = $tax > 0 ? $this->resolveOutputVatAccount() : null;

        if ($vatAccount === null) {
            // Keep DR=CR when output VAT is unmapped: recognise it in revenue.
            $revenueCredit += $tax;
        }

        $entries = [];

        if ($total > 0) {
            $entries[] = [
                'account_id' => $customerAccount,
                'type' => 'D',
                'amount' => $total,
                'narration' => 'Customer receivable',
            ];
        }

        if ($revenueCredit !== 0) {
            $entries[] = [
                'account_id' => $revenueAccount,
                'type' => 'C',
                'amount' => abs($revenueCredit),
                'narration' => 'Sales',
            ];
        }

        if ($vatAccount !== null && $tax > 0) {
            $entries[] = [
                'account_id' => $vatAccount,
                'type' => 'C',
                'amount' => $tax,
                'narration' => 'Output VAT',
            ];
        }

        $cogsTotal = $this->cogsTotal($document, $costs);
        $inventoryAccount = $cogsTotal > 0 ? $this->resolveInventoryAccount() : null;
        $cogsAccount = $cogsTotal > 0 ? $this->resolveCogsAccount() : null;

        if ($cogsTotal > 0 && $inventoryAccount !== null && $cogsAccount !== null) {
            $entries[] = [
                'account_id' => $cogsAccount,
                'type' => 'D',
                'amount' => $cogsTotal,
                'narration' => 'Cost of goods sold',
            ];
            $entries[] = [
                'account_id' => $inventoryAccount,
                'type' => 'C',
                'amount' => $cogsTotal,
                'narration' => 'Inventory release',
            ];
        }

        return $entries;
    }

    /**
     * Build the reversal of the posting entries for a cancellation.
     *
     * @return array<int, array{account_id: int, type: 'D'|'C', amount: int, narration: string}>
     */
    private function buildCancellationEntries(
        SalesDocument $document,
        int $revenueAccount,
        int $customerAccount,
    ): array {
        $total = (int) $document->total_amount;
        $tax = (int) $document->tax_amount;

        $revenueCredit = (int) $document->subtotal
            - (int) $document->discount_amount
            + (int) $document->shipping_charge
            + (int) $document->bill_sundry_amount
            + (int) $document->round_off;

        $vatAccount = $tax > 0 ? $this->resolveOutputVatAccount() : null;

        if ($vatAccount === null) {
            $revenueCredit += $tax;
        }

        $entries = [];

        if ($total > 0) {
            $entries[] = [
                'account_id' => $customerAccount,
                'type' => 'C',
                'amount' => $total,
                'narration' => 'Customer receivable reversal',
            ];
        }

        if ($revenueCredit !== 0) {
            $entries[] = [
                'account_id' => $revenueAccount,
                'type' => 'D',
                'amount' => abs($revenueCredit),
                'narration' => 'Sales reversal',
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

        $cogsTotal = $this->cogsTotalFromSnapshots($document);
        $inventoryAccount = $cogsTotal > 0 ? $this->resolveInventoryAccount() : null;
        $cogsAccount = $cogsTotal > 0 ? $this->resolveCogsAccount() : null;

        if ($cogsTotal > 0 && $inventoryAccount !== null && $cogsAccount !== null) {
            $entries[] = [
                'account_id' => $cogsAccount,
                'type' => 'C',
                'amount' => $cogsTotal,
                'narration' => 'Cost of goods sold reversal',
            ];
            $entries[] = [
                'account_id' => $inventoryAccount,
                'type' => 'D',
                'amount' => $cogsTotal,
                'narration' => 'Inventory restore',
            ];
        }

        return $entries;
    }

    /**
     * @param  array<int, int>  $costs
     */
    private function cogsTotal(SalesDocument $document, array $costs): int
    {
        $total = 0;

        foreach ($document->items as $item) {
            $cost = (int) ($costs[(int) $item->id] ?? $item->unit_cost ?? 0);
            $total += MoneyPrecision::multiplyByQuantity($cost, $item->quantity);
        }

        return $total;
    }

    private function cogsTotalFromSnapshots(SalesDocument $document): int
    {
        $total = 0;

        foreach ($document->items as $item) {
            $total += MoneyPrecision::multiplyByQuantity((int) $item->unit_cost, $item->quantity);
        }

        return $total;
    }

    /**
     * Resolve the cost snapshot for a line from the latest stock master
     * valuation. Falls back to 0 (with a warning) when no master exists.
     */
    private function resolveItemCost(SalesDocument $document, SalesDocumentItem $item): int
    {
        $query = StockMaster::query()
            ->where('item_id', $item->item_id)
            ->where('item_variant_id', $item->item_variant_id)
            ->where('item_unit_id', $item->item_unit_id);

        if ($document->branch_id !== null) {
            $query->where('branch_id', $document->branch_id);
        }

        $master = $query->first();

        if ($master === null) {
            Log::warning('Sales post: no stock master found for line; posting cost 0.', [
                'sales_document_id' => (int) $document->id,
                'sales_document_item_id' => (int) $item->id,
                'item_id' => (int) $item->item_id,
            ]);

            return 0;
        }

        $average = (int) $master->average_cost;
        $lastPurchase = (int) $master->last_purchase_cost;

        return max($average > 0 ? $average : $lastPurchase, 0);
    }

    private function resolveCustomerAccount(SalesDocument $document): ?int
    {
        return $this->accountResolver->resolve(
            $document->customer_id,
            ['SUNDRY_DEBTORS', 'Sundry Debtors', 'CUSTOMER_LEDGER', 'Customer Ledger', 'Trade Receivables'],
            null,
        );
    }

    private function resolveRevenueAccount(SalesDocument $document): ?int
    {
        return $this->accountResolver->resolve(
            $document->account_id,
            ['SALES', 'Sales', 'LOCAL_TAXABLE_SALES', 'Local Taxable Sales', 'SERVICE_SALES', 'Service Sales'],
            'sales%',
        );
    }

    private function resolveOutputVatAccount(): ?int
    {
        return $this->accountResolver->resolve(
            null,
            ['OUTPUT_VAT', 'Output VAT', 'OUTPUT_VAT_VAT_PAYABLE', 'Output VAT / VAT Payable', 'VAT Payable to IRD'],
            '%output%vat%',
        );
    }

    private function resolveInventoryAccount(): ?int
    {
        return $this->accountResolver->resolve(
            null,
            ['INVENTORY', 'Inventory / Stock Account', 'Inventory / Stock', 'Inventory'],
            null,
        );
    }

    private function resolveCogsAccount(): ?int
    {
        return $this->accountResolver->resolve(
            null,
            ['COGS', 'Cost of Goods Sold'],
            '%cost%goods%',
        );
    }

    private function resolveVoucherType(string $code, string $name): VoucherType
    {
        $type = VoucherType::query()
            ->where(function ($query) use ($code, $name): void {
                $query->where('code', $code)->orWhere('name', $name);
            })
            ->first();

        if ($type !== null) {
            return $type;
        }

        return VoucherType::query()->firstOrCreate(
            ['code' => $code],
            [
                'name' => $name,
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

    private function actorId(): ?int
    {
        $id = Auth::guard('api')->id() ?? Auth::id();

        return $id !== null ? (int) $id : null;
    }

    private function transaction(callable $callback): mixed
    {
        return DB::connection('company')->transaction($callback);
    }
}
