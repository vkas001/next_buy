<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Services;

use App\Services\Accounting\VoucherPostingService;
use Ibiz\Modules\Accounting\Models\Voucher\TdsEntry;
use Ibiz\Modules\Accounting\Models\Voucher\VoucherType;
use Ibiz\Modules\Inventory\Models\Stock\StockTransactionType;
use Ibiz\Modules\Inventory\Services\StockMovementService;
use Ibiz\Modules\Masters\Support\MoneyPrecision;
use Ibiz\Modules\Purchase\Exceptions\PurchaseBlockerException;
use Ibiz\Modules\Purchase\Models\PurchaseBill;
use Ibiz\Modules\Purchase\Models\PurchaseBillItem;
use Ibiz\Modules\Purchase\Models\PurchaseReturn;
use Ibiz\Modules\Purchase\Models\PurchaseReturnItem;
use Ibiz\Modules\Purchase\Support\CompanyAccountResolver;
use Ibiz\Modules\Purchase\Support\PurchaseNumberAllocator;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Owns the Purchase Return / Debit Note lifecycle (draft → posted).
 *
 * Design §5 (v2-purchase-design.md): a return reverses a posted purchase bill.
 * Posting is row-locked and idempotent and, in one transaction:
 *  - posts a reversal voucher (DR supplier payable, CR purchase account) that
 *    reverses input VAT and (when `reverse_tds`) TDS **proportionally** to the
 *    returned lines — never just the net;
 *  - moves stock OUT through the single inventory conduit
 *    (`StockMovementService`, R3) at the **original bill line cost** — never
 *    the current weighted average.
 *
 * A GRN-source return never cancels the GRN (§5.1 B12): the GRN remains the
 * append-only stock-in record; the return is its own outbound reversal.
 * Returnable quantities are derived from posted bill lines minus the already
 * returned quantity tracked on `purchase_return_items` (there is no
 * `quantity_returned` column). Money is integer minor units (skill R58);
 * quantities are decimal(15,3).
 */
final class PurchaseReturnService
{
    public const SOURCE_TYPE = 'purchase_return';

    public const STOCK_REFERENCE_TYPE = 'purchase_return';

    private const QTY_TOLERANCE = 0.0005;

    public function __construct(
        protected VoucherPostingService $voucherPosting,
        protected StockMovementService $stockMovement,
        protected CompanyAccountResolver $companyAccountResolver,
        protected PurchaseNumberAllocator $numberAllocator,
    ) {}

    /**
     * Create a draft return from validated input, recomputing every amount
     * server-side from the original bill line snapshots.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, int $userId): PurchaseReturn
    {
        return $this->connection()->transaction(function () use ($data, $userId): PurchaseReturn {
            $bill = PurchaseBill::query()
                ->whereKey((int) $data['purchase_bill_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($bill->status !== 'posted') {
                throw new PurchaseBlockerException(
                    'purchase_return_bill_not_posted',
                    'Only a posted purchase bill can be returned.'
                );
            }

            $return = new PurchaseReturn;
            $return->fill([
                'fiscal_year_id' => $data['fiscal_year_id'] ?? $bill->fiscal_year_id,
                'purchase_bill_id' => (int) $bill->id,
                // Always derived from the source bill — never trust a client
                // supplier, or a debit note could credit an unrelated supplier.
                'supplier_account_id' => $bill->supplier_account_id,
                'return_date' => $data['return_date'] ?? now()->toDateString(),
                'supplier_note_number' => $data['supplier_note_number'] ?? null,
                'supplier_note_date' => $data['supplier_note_date'] ?? null,
                'reason' => $data['reason'] ?? null,
                'reference_no' => $data['reference_no'] ?? null,
                'narration' => $data['narration'] ?? null,
                'reverse_tds' => (bool) ($data['reverse_tds'] ?? false),
                'status' => 'draft',
            ]);
            $return->created_by = $userId;
            $return->updated_by = $userId;
            $return->return_number = $this->numberAllocator->allocate(
                'purchase.return',
                'PR',
                'purchase_return',
                PurchaseReturn::class,
                $return->fiscal_year_id,
                'return_number'
            );
            $return->save();

            $this->syncItems($return, $bill, array_values((array) ($data['items'] ?? [])));

            return $this->loadReturn($return);
        });
    }

    /**
     * Replace a draft return's editable content and lines.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(PurchaseReturn $return, array $data): PurchaseReturn
    {
        return $this->connection()->transaction(function () use ($return, $data): PurchaseReturn {
            $locked = $this->lockReturn($return);
            $this->assertDraft($locked);

            $bill = PurchaseBill::query()
                ->whereKey($locked->purchase_bill_id)
                ->lockForUpdate()
                ->firstOrFail();

            foreach ([
                'return_date',
                'supplier_note_number',
                'supplier_note_date',
                'reason',
                'reference_no',
                'narration',
            ] as $field) {
                if (array_key_exists($field, $data)) {
                    $locked->{$field} = $data[$field];
                }
            }

            if (array_key_exists('reverse_tds', $data)) {
                $locked->reverse_tds = (bool) $data['reverse_tds'];
            }

            $locked->updated_by = $this->actorId();
            $locked->save();

            if (array_key_exists('items', $data)) {
                $this->syncItems($locked, $bill, array_values((array) $data['items']));
            }

            return $this->loadReturn($locked);
        });
    }

    /**
     * Discard a draft return. Posted returns are immutable (a posted return is
     * itself the debit note; reversing it is a separate `reversed` transition).
     */
    public function destroy(PurchaseReturn $return): void
    {
        $this->connection()->transaction(function () use ($return): void {
            $locked = $this->lockReturn($return);

            if ($locked->status !== 'draft') {
                throw new PurchaseBlockerException(
                    'purchase_return_not_deletable',
                    'Only draft purchase returns can be deleted.'
                );
            }

            $locked->items()->delete();
            $locked->delete();
        });
    }

    /**
     * Cancel a draft return (plain discard — pre-post only). The source GRN is
     * never touched (§5.1 B12); a posted return cannot be cancelled.
     */
    public function cancel(PurchaseReturn $return): PurchaseReturn
    {
        return $this->connection()->transaction(function () use ($return): PurchaseReturn {
            $locked = $this->lockReturn($return);

            if ($locked->status !== 'draft') {
                throw new PurchaseBlockerException(
                    'purchase_return_not_cancellable',
                    'Only draft purchase returns can be cancelled; a posted return is reversed instead.'
                );
            }

            $locked->items()->delete();
            $locked->delete();

            return $locked;
        });
    }

    /**
     * Row-locked, idempotent post: draft → posted in one transaction.
     *
     * Recomputes the header totals from the stored lines, reverses input VAT
     * and (when enabled) TDS proportionally, posts the balanced reversal
     * voucher, and moves the returned quantities OUT at the original bill
     * line cost.
     */
    public function post(PurchaseReturn $return): PurchaseReturn
    {
        return $this->connection()->transaction(function () use ($return): PurchaseReturn {
            $locked = $this->lockReturn($return);

            if ($locked->status === 'reversed') {
                throw new PurchaseBlockerException(
                    'purchase_return_reversed',
                    'A reversed purchase return cannot be posted.'
                );
            }

            $existing = $this->voucherPosting->existingFor(self::SOURCE_TYPE, (int) $locked->id);

            if ($locked->status === 'posted' || $existing !== null) {
                return $this->loadReturn($locked);
            }

            $bill = PurchaseBill::query()
                ->whereKey($locked->purchase_bill_id)
                ->lockForUpdate()
                ->firstOrFail();

            $items = $locked->items()->get();

            if ($items->isEmpty()) {
                throw new PurchaseBlockerException(
                    'purchase_return_empty',
                    'A purchase return needs at least one line to post.'
                );
            }

            $totals = $this->computeTotals($locked, $items);
            $locked->fill($totals);

            $locked->tds_amount = $locked->reverse_tds
                ? $this->proportionalTds($bill, $totals['taxable_amount'])
                : 0;

            $entries = $this->buildVoucherEntries($locked, $bill, $totals);

            $voucher = $this->voucherPosting->post([
                'number' => 'PRV-'.str_pad((string) $locked->id, 8, '0', STR_PAD_LEFT),
                'date' => $locked->return_date?->format('Y-m-d') ?? now()->format('Y-m-d'),
                'voucher_type_id' => (int) $this->resolveVoucherType()->id,
                'narration' => 'Purchase return '.$locked->return_number,
                'reference' => $locked->return_number,
                'source_type' => self::SOURCE_TYPE,
                'source_id' => (int) $locked->id,
                'entries' => $entries,
            ]);

            $this->postStockOut($locked, $bill, $items);

            $locked->voucher_id = $voucher->id;
            $locked->status = 'posted';
            $locked->posted_by = $this->actorId();
            $locked->posted_at = now();
            $locked->save();

            return $this->loadReturn($locked);
        });
    }

    /**
     * Row-locked, idempotent reversal of a POSTED return: posts a mirror
     * (D↔C flipped) voucher and moves the returned quantities back IN at the
     * original bill cost, then marks the return `reversed`.
     *
     * A posted return is immutable (it is the debit note); this is the separate
     * `reversed` transition referenced across the schema/model.
     */
    public function reverse(PurchaseReturn $return, ?string $reason = null): PurchaseReturn
    {
        return $this->connection()->transaction(function () use ($return, $reason): PurchaseReturn {
            $locked = $this->lockReturn($return);

            if ($locked->status === 'reversed') {
                return $this->loadReturn($locked);
            }

            if ($locked->status !== 'posted') {
                throw new PurchaseBlockerException(
                    'purchase_return_not_reversible',
                    'Only a posted purchase return can be reversed.'
                );
            }

            if ($locked->voucher_id !== null) {
                $details = $this->connection()->table('voucher_details')
                    ->where('voucher_id', $locked->voucher_id)
                    ->get();

                $entries = [];
                foreach ($details as $detail) {
                    $entries[] = [
                        'account_id' => (int) $detail->company_account_id,
                        'type' => $detail->type === 'D' ? 'C' : 'D',
                        'amount' => (int) $detail->amount,
                        'narration' => 'Reversal: '.($detail->narration ?? ''),
                    ];
                }

                if ($entries !== []) {
                    $voucher = $this->voucherPosting->post([
                        'number' => 'PRR-'.str_pad((string) $locked->id, 8, '0', STR_PAD_LEFT),
                        'date' => now()->toDateString(),
                        'voucher_type_id' => (int) $this->resolveVoucherType()->id,
                        'narration' => 'Purchase return reversal '.$locked->return_number,
                        'reference' => $locked->return_number,
                        'source_type' => self::SOURCE_TYPE.'_reversal',
                        'source_id' => (int) $locked->id,
                        'entries' => $entries,
                    ]);

                    $locked->reversal_voucher_id = $voucher->id;
                }
            }

            $bill = PurchaseBill::query()
                ->whereKey($locked->purchase_bill_id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->postStockInReversal($locked, $bill);

            $locked->status = 'reversed';
            $locked->reversed_at = now();
            $locked->reversed_by = $this->actorId();
            $locked->reversal_reason = $reason;
            $locked->save();

            return $this->loadReturn($locked);
        });
    }

    /**
     * Move the reversed quantities back IN at the original bill line cost.
     */
    private function postStockInReversal(PurchaseReturn $return, PurchaseBill $bill): void
    {
        $billItemCosts = PurchaseBillItem::query()
            ->where('purchase_bill_id', $bill->id)
            ->pluck('rate', 'id');

        StockTransactionType::query()->firstOrCreate(
            ['code' => 'purchase_return_in'],
            [
                'name' => 'Purchase Return In',
                'movement_type' => 'in',
                'affects_valuation' => true,
                'affects_accounting' => true,
            ]
        );

        foreach ($return->items()->get() as $item) {
            $quantity = round((float) $item->quantity, 3);

            if ($quantity <= 0) {
                continue;
            }

            $unitCost = (int) ($billItemCosts[$item->purchase_bill_item_id] ?? $item->rate);

            $this->stockMovement->postMovement([
                'type_code' => 'purchase_return_in',
                'fiscal_year_id' => $return->fiscal_year_id,
                'branch_id' => config('tenant.branch_id'),
                'item_id' => $item->item_id,
                'item_variant_id' => $item->item_variant_id,
                'item_unit_id' => $item->item_unit_id,
                'quantity' => $quantity,
                'unit_cost' => $unitCost,
                'reference_type' => self::STOCK_REFERENCE_TYPE,
                'reference_id' => (int) $return->id,
                'reference_number' => $return->return_number,
                'narration' => 'Purchase return reversal '.$return->return_number,
                'transaction_date' => now()->toDateString(),
                'created_by' => $this->actorId(),
            ]);
        }
    }

    /**
     * Persist the lines of a return, recomputing the per-line snapshots and the
     * header totals from the original bill line (server authoritative).
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    private function syncItems(PurchaseReturn $return, PurchaseBill $bill, array $items): void
    {
        $return->items()->delete();

        if ($items === []) {
            $return->fill($this->emptyTotals());
            $return->save();

            return;
        }

        $billItems = PurchaseBillItem::query()
            ->where('purchase_bill_id', $bill->id)
            ->get()
            ->keyBy('id');

        $returned = $this->returnedQuantities($bill, (int) $return->id);
        $requestedByLine = [];

        foreach ($items as $index => $item) {
            $billItemId = (int) ($item['purchase_bill_item_id'] ?? 0);
            $billItem = $billItems->get($billItemId);

            if ($billItem === null) {
                throw new PurchaseBlockerException(
                    'purchase_return_line_invalid',
                    "Return line #{$billItemId} does not belong to the source purchase bill."
                );
            }

            $quantity = round((float) ($item['quantity'] ?? 0), 3);

            if ($quantity <= 0) {
                throw new PurchaseBlockerException(
                    'purchase_return_quantity_invalid',
                    'Every return line must have a positive quantity.'
                );
            }

            $requestedByLine[$billItemId] = ($requestedByLine[$billItemId] ?? 0) + $quantity;

            $billed = (float) $billItem->quantity;
            $already = (float) ($returned[$billItemId] ?? 0);

            if ($requestedByLine[$billItemId] + $already - $billed > self::QTY_TOLERANCE) {
                throw new PurchaseBlockerException(
                    'purchase_return_over_return',
                    "Returning {$requestedByLine[$billItemId]} on bill line #{$billItemId} exceeds the returnable quantity."
                );
            }

            $line = $this->computeLine($item, $billItem, $billed);

            $return->items()->create([
                'purchase_bill_item_id' => $billItemId,
                'item_id' => $billItem->item_id,
                'item_variant_id' => $billItem->item_variant_id,
                'item_unit_id' => $billItem->item_unit_id,
                'warehouse_id' => $item['warehouse_id'] ?? null,
                'line_no' => $index + 1,
                'quantity' => $quantity,
                'rate' => $line['rate'],
                'discount_amount' => $line['discount_amount'],
                'taxable_amount' => $line['taxable_amount'],
                'tax_rate' => $line['tax_rate'],
                'tax_amount' => $line['tax_amount'],
                'line_total' => $line['line_total'],
                'reason' => $item['reason'] ?? null,
                'notes' => $item['notes'] ?? null,
            ]);
        }

        $return->fill($this->computeTotals($return, $return->items()->get()));
        $return->save();
    }

    /**
     * Compute one return line from the original bill line snapshot.
     *
     * @param  array<string, mixed>  $item
     * @return array{rate: int, discount_amount: int, taxable_amount: int, tax_rate: float, tax_amount: int, line_total: int}
     */
    public function computeLine(array $item, PurchaseBillItem $billItem, float $billedQuantity): array
    {
        $quantity = round((float) ($item['quantity'] ?? 0), 3);
        $rate = (int) $billItem->rate;
        $share = $billedQuantity > 0 ? min($quantity / $billedQuantity, 1.0) : 0.0;

        $gross = MoneyPrecision::multiplyByQuantity($rate, $quantity);
        $discount = (int) round((int) $billItem->discount_amount * $share);
        $taxable = $gross - $discount;
        $tax = (int) round((int) $billItem->tax_amount * $share);
        $taxRate = $taxable > 0 ? round($tax / $taxable * 100, 2) : 0.0;

        return [
            'rate' => $rate,
            'discount_amount' => $discount,
            'taxable_amount' => $taxable,
            'tax_rate' => $taxRate,
            'tax_amount' => $tax,
            'line_total' => $taxable + $tax,
        ];
    }

    /**
     * @return array{gross_amount: int, discount_amount: int, taxable_amount: int, tax_amount: int, bill_sundry_amount: int, round_off: int, grand_total: int}
     */
    private function emptyTotals(): array
    {
        return [
            'gross_amount' => 0,
            'discount_amount' => 0,
            'taxable_amount' => 0,
            'tax_amount' => 0,
            'bill_sundry_amount' => 0,
            'round_off' => 0,
            'grand_total' => 0,
        ];
    }

    /**
     * Server-authoritative header totals from the stored return lines.
     *
     * @param  Collection<int, PurchaseReturnItem>  $items
     * @return array{gross_amount: int, discount_amount: int, taxable_amount: int, tax_amount: int, bill_sundry_amount: int, round_off: int, grand_total: int}
     */
    private function computeTotals(PurchaseReturn $return, $items): array
    {
        $gross = 0;
        $discount = 0;
        $taxable = 0;
        $tax = 0;

        foreach ($items as $item) {
            $gross += MoneyPrecision::multiplyByQuantity((int) $item->rate, $item->quantity);
            $discount += (int) $item->discount_amount;
            $taxable += (int) $item->taxable_amount;
            $tax += (int) $item->tax_amount;
        }

        return [
            'gross_amount' => $gross,
            'discount_amount' => $discount,
            'taxable_amount' => $taxable,
            'tax_amount' => $tax,
            'bill_sundry_amount' => 0,
            'round_off' => 0,
            'grand_total' => $taxable + $tax,
        ];
    }

    /**
     * Quantities already returned for each bill line, excluding cancelled and
     * the return currently being edited.
     *
     * @return array<int, float>
     */
    private function returnedQuantities(PurchaseBill $bill, int $exceptReturnId = 0): array
    {
        $query = $this->connection()->table('purchase_return_items')
            ->join('purchase_returns', 'purchase_returns.id', '=', 'purchase_return_items.purchase_return_id')
            ->where('purchase_returns.purchase_bill_id', $bill->id)
            ->where('purchase_returns.status', '!=', 'cancelled');

        if ($exceptReturnId > 0) {
            $query->where('purchase_returns.id', '!=', $exceptReturnId);
        }

        return $query
            ->groupBy('purchase_return_items.purchase_bill_item_id')
            ->selectRaw('purchase_return_items.purchase_bill_item_id as bill_item_id, SUM(purchase_return_items.quantity) as returned_quantity')
            ->pluck('returned_quantity', 'bill_item_id')
            ->map(fn ($value): float => (float) $value)
            ->all();
    }

    /**
     * TDS to reverse, proportional to the returned taxable value against the
     * bill's taxable value. Reads the bill's `tds_entries` (none → zero).
     */
    private function proportionalTds(PurchaseBill $bill, int $returnedTaxable): int
    {
        $billTaxable = 0;

        foreach ($bill->items()->get() as $item) {
            $billTaxable += MoneyPrecision::multiplyByQuantity((int) $item->rate, $item->quantity) - (int) $item->discount_amount;
        }

        if ($billTaxable <= 0 || $returnedTaxable <= 0) {
            return 0;
        }

        $billTds = (int) TdsEntry::query()
            ->whereIn('source_type', ['purchase_bill', PurchaseBill::class])
            ->where('source_id', (int) $bill->id)
            ->sum('tds_amount');

        if ($billTds <= 0) {
            return 0;
        }

        return (int) round($billTds * min($returnedTaxable / $billTaxable, 1.0));
    }

    /**
     * Build the balanced reversal voucher:
     *   DR supplier payable (gross − TDS)
     *   DR TDS payable       (when reverse_tds)
     *   CR purchase account  (net; includes VAT when not claimable)
     *   CR input VAT         (when claimable)
     *
     * @param  array<string, int>  $totals
     * @return array<int, array{account_id: int, type: 'D'|'C', amount: int, narration: string}>
     */
    private function buildVoucherEntries(PurchaseReturn $return, PurchaseBill $bill, array $totals): array
    {
        $taxable = (int) $totals['taxable_amount'];
        $tax = (int) $totals['tax_amount'];
        $tds = (int) $return->tds_amount;
        $gross = $taxable + $tax;

        $supplierAccount = $this->companyAccountResolver->resolve(
            $return->supplier_account_id,
            ['SUNDRY_CREDITORS', 'Sundry Creditors', 'SUPPLIER_LEDGER', 'Supplier Ledger'],
            'supplier%'
        );

        if ($supplierAccount === null) {
            throw new PurchaseBlockerException(
                'supplier_account_missing',
                'No supplier payable account could be resolved for this return.'
            );
        }

        $purchaseAccount = $this->resolvePurchaseAccount($bill);

        if ($purchaseAccount === null) {
            throw new PurchaseBlockerException(
                'purchase_account_missing',
                'No purchase account could be resolved for this return.'
            );
        }

        $claimable = (bool) ($bill->purchaseType?->vat_claimable ?? true);
        $inputVatAccount = $claimable && $tax > 0 ? $this->resolveInputVatAccount() : null;

        $entries = [];

        $supplierDebit = $gross - $tds;

        if ($supplierDebit > 0) {
            $entries[] = [
                'account_id' => $supplierAccount,
                'type' => 'D',
                'amount' => $supplierDebit,
                'narration' => 'Supplier payable reversal',
            ];
        }

        if ($tds > 0) {
            $tdsAccount = $this->resolveTdsPayableAccount();

            if ($tdsAccount === null) {
                throw new PurchaseBlockerException(
                    'tds_payable_account_missing',
                    'No TDS payable account could be resolved for the reversed TDS.'
                );
            }

            $entries[] = [
                'account_id' => $tdsAccount,
                'type' => 'D',
                'amount' => $tds,
                'narration' => 'TDS reversal',
            ];
        }

        $purchaseCredit = $taxable + ($claimable && $inputVatAccount !== null ? 0 : $tax);

        if ($purchaseCredit > 0) {
            $entries[] = [
                'account_id' => $purchaseAccount,
                'type' => 'C',
                'amount' => $purchaseCredit,
                'narration' => 'Purchase reversal',
            ];
        }

        if ($claimable && $tax > 0 && $inputVatAccount !== null) {
            $entries[] = [
                'account_id' => $inputVatAccount,
                'type' => 'C',
                'amount' => $tax,
                'narration' => 'Input VAT reversal',
            ];
        }

        if ($entries === []) {
            throw new PurchaseBlockerException(
                'purchase_return_empty',
                'The purchase return produced no voucher entries.'
            );
        }

        return $entries;
    }

    /**
     * Move the returned quantities OUT of stock at the original bill line cost.
     *
     * @param  Collection<int, PurchaseReturnItem>  $items
     */
    private function postStockOut(PurchaseReturn $return, PurchaseBill $bill, $items): void
    {
        $billItemCosts = PurchaseBillItem::query()
            ->where('purchase_bill_id', $bill->id)
            ->pluck('rate', 'id');

        $this->ensureReturnType();
        $userId = $this->actorId();

        foreach ($items as $item) {
            $quantity = round((float) $item->quantity, 3);

            if ($quantity <= 0) {
                continue;
            }

            $unitCost = (int) ($billItemCosts[$item->purchase_bill_item_id] ?? $item->rate);

            $this->stockMovement->postMovement([
                'type_code' => 'purchase_return_out',
                'fiscal_year_id' => $return->fiscal_year_id,
                'branch_id' => config('tenant.branch_id'),
                'item_id' => $item->item_id,
                'item_variant_id' => $item->item_variant_id,
                'item_unit_id' => $item->item_unit_id,
                'quantity' => $quantity,
                'unit_cost' => $unitCost,
                'reference_type' => self::STOCK_REFERENCE_TYPE,
                'reference_id' => (int) $return->id,
                'reference_number' => $return->return_number,
                'narration' => 'Purchase return '.$return->return_number,
                'transaction_date' => $return->return_date?->format('Y-m-d') ?? now()->toDateString(),
                'created_by' => $userId,
            ]);
        }
    }

    /**
     * Create the outbound return movement type on demand when it is missing.
     */
    private function ensureReturnType(): void
    {
        StockTransactionType::query()->firstOrCreate(
            ['code' => 'purchase_return_out'],
            [
                'name' => 'Purchase Return Out',
                'movement_type' => 'out',
                'affects_valuation' => true,
                'affects_accounting' => true,
            ]
        );
    }

    private function resolvePurchaseAccount(PurchaseBill $bill): ?int
    {
        return $this->companyAccountResolver->resolve(
            $bill->purchaseType?->default_company_account_id,
            ['PURCHASE', 'Purchase', 'PURCHASE_ACCOUNT', 'Purchase Account', 'LOCAL_TAXABLE_PURCHASE', 'Local Taxable Purchase'],
            'purchase%'
        );
    }

    private function resolveInputVatAccount(): ?int
    {
        return $this->companyAccountResolver->resolve(
            null,
            ['INPUT_VAT', 'Input VAT', 'INPUT_VAT_VAT_RECEIVABLE', 'Input VAT / VAT Receivable'],
            '%input%vat%'
        );
    }

    private function resolveTdsPayableAccount(): ?int
    {
        return $this->companyAccountResolver->resolve(
            null,
            ['TDS_PAYABLE', 'TDS Payable', 'Tds Payable'],
            '%tds%payable%'
        );
    }

    private function assertDraft(PurchaseReturn $return): void
    {
        if ($return->status !== 'draft') {
            throw new PurchaseBlockerException(
                'purchase_return_not_editable',
                "A {$return->status} purchase return cannot be edited."
            );
        }
    }

    private function lockReturn(PurchaseReturn $return): PurchaseReturn
    {
        return PurchaseReturn::query()
            ->whereKey($return->getKey())
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function loadReturn(PurchaseReturn $return): PurchaseReturn
    {
        return $return->fresh(['items.item', 'items.itemUnit', 'purchaseBill', 'supplier', 'voucher']);
    }

    private function resolveVoucherType(): VoucherType
    {
        $type = VoucherType::query()
            ->where(function ($query): void {
                $query->where('code', 'PUR')->orWhere('name', 'Purchase Voucher');
            })
            ->first();

        return $type ?? VoucherType::query()->firstOrCreate(
            ['code' => 'PUR'],
            [
                'name' => 'Purchase Voucher',
                'affects_inventory' => 'no',
                'affects_accounting' => 'yes',
                'is_active' => true,
            ]
        );
    }

    private function actorId(): ?int
    {
        $id = Auth::guard('api')->id() ?? Auth::id();

        return $id !== null ? (int) $id : null;
    }

    private function connection(): Connection
    {
        return DB::connection('company');
    }
}
