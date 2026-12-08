<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Services;

use App\Services\Accounting\VoucherPostingService;
use Ibiz\Modules\Accounting\Models\Voucher\Voucher;
use Ibiz\Modules\Accounting\Models\Voucher\VoucherType;
use Ibiz\Modules\Billing\Models\BillSundry;
use Ibiz\Modules\Inventory\Models\Stock\StockTransaction;
use Ibiz\Modules\Inventory\Services\StockMovementService;
use Ibiz\Modules\Purchase\Models\GoodReceiptItem;
use Ibiz\Modules\Purchase\Models\GoodReceiptNote;
use Ibiz\Modules\Purchase\Models\PurchaseBill;
use Ibiz\Modules\Purchase\Models\PurchaseBillItem;
use Ibiz\Modules\Purchase\Support\CompanyAccountResolver;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Purchase bill posting pipeline: preview → lock → post, plus the idempotency
 * and blocker checks that gate it.
 *
 * Design §3.3 (v2-purchase-design.md): GRN-linked bills post the liability
 * voucher only (stock already landed at GRN confirm); direct bills also post
 * stock IN through the inventory write path. Money is integer minor units.
 *
 * Split out of {@see PurchaseBillService} (which owns CRUD/totals) so the money
 * path lives in one place, mirroring the sales module's SalesPostingService.
 */
final class PurchaseBillPostingService
{
    /** Quantity tolerance for purchase over-receive eligibility (R59). */
    private const QTY_TOLERANCE = 0.0005;

    public function __construct(
        protected VoucherPostingService $voucherPosting,
        protected StockMovementService $stockMovement,
        protected CompanyAccountResolver $companyAccountResolver,
        protected PurchaseBillService $bills,
    ) {}

    /**
     * Read-only preview: blockers, idempotency flags, stock and voucher preview.
     *
     * @return array<string, mixed>
     */
    public function preview(PurchaseBill $bill): array
    {
        $bill = $this->bills->loadBill($bill);

        $items = $bill->items;
        $recomputed = $this->bills->computeTotals($this->itemRows($bill), $this->bills->sundryRows($bill));

        $blockers = [];
        $warnings = [];

        if ($items->isEmpty()) {
            $blockers[] = $this->issue(
                'bill_totals_inconsistent',
                'The purchase bill has no lines; totals cannot be verified.'
            );
        } elseif (! $this->totalsMatch($bill, $recomputed)) {
            $blockers[] = $this->issue(
                'bill_totals_inconsistent',
                'Stored bill totals do not match the server-recomputed line totals.'
            );
        }

        $grnIds = $items->pluck('good_receipt_note_id')->filter()->unique()->values();
        $grns = GoodReceiptNote::query()
            ->whereIn('id', $grnIds->all())
            ->get()
            ->keyBy('id');

        foreach ($grnIds as $grnId) {
            $grn = $grns->get((int) $grnId);

            if ($grn === null || $grn->status !== 'confirmed') {
                $blockers[] = $this->issue(
                    'grn_stock_missing',
                    "The linked GRN #{$grnId} is not confirmed; its stock-in was never posted."
                );

                continue;
            }

            $grnStockExists = StockTransaction::query()
                ->where('reference_type', PurchaseBillService::GRN_STOCK_REFERENCE_TYPE)
                ->where('reference_id', (int) $grnId)
                ->exists();

            if (! $grnStockExists) {
                $blockers[] = $this->issue(
                    'grn_stock_missing',
                    "No stock movement exists for the linked GRN #{$grnId}."
                );
            }

            $legacyVoucherExists = Voucher::query()
                ->where('source_type', PurchaseBillService::GRN_VOUCHER_SOURCE_TYPE)
                ->where('source_id', (int) $grnId)
                ->exists();

            if ($legacyVoucherExists) {
                $blockers[] = $this->issue(
                    'legacy_grn_voucher_exists',
                    "A legacy voucher already posted supplier liability for GRN #{$grnId}."
                );
            }
        }

        $grnItemIds = $items->pluck('good_receipt_item_id')->filter()->unique()->values();
        $grnItems = GoodReceiptItem::query()
            ->whereIn('id', $grnItemIds->all())
            ->get()
            ->keyBy('id');

        // Sum billed quantity per GRN line across ALL non-cancelled bills (not
        // just this bill) so the same GRN line cannot be billed more than once.
        $billedByGrnItem = PurchaseBillItem::query()
            ->whereIn('good_receipt_item_id', $grnItemIds->all())
            ->whereHas('purchaseBill', fn ($query) => $query->where('status', '!=', 'cancelled'))
            ->groupBy('good_receipt_item_id')
            ->selectRaw('good_receipt_item_id, SUM(quantity) as billed')
            ->pluck('billed', 'good_receipt_item_id');

        foreach ($items as $item) {
            if ($item->good_receipt_item_id === null) {
                continue;
            }

            $grnItem = $grnItems->get((int) $item->good_receipt_item_id);

            if ($grnItem === null) {
                $blockers[] = $this->issue(
                    'grn_stock_missing',
                    "The linked GRN line #{$item->good_receipt_item_id} could not be found."
                );

                continue;
            }

            $billedQuantity = (float) ($billedByGrnItem[$item->good_receipt_item_id] ?? 0);
            $accepted = (float) $grnItem->quantity_accepted;

            if ($billedQuantity > $accepted + self::QTY_TOLERANCE) {
                $blockers[] = $this->issue(
                    'bill_quantity_exceeds_grn_accepted_quantity',
                    "Billed quantity {$billedQuantity} exceeds the accepted quantity {$accepted} on GRN line #{$grnItem->id}."
                );
            }
        }

        $mode = $this->resolveMode($items);

        if ($mode === 'mixed') {
            $blockers[] = $this->issue(
                'mixed_bill_not_supported',
                'A purchase bill cannot mix GRN-linked and direct lines; split it into separate bills.'
            );
        }

        $blockers = $this->uniqueIssues($blockers);

        $existingVoucher = $this->voucherPosting->existingFor(PurchaseBillService::SOURCE_TYPE, (int) $bill->id);
        $existingStock = $this->existingStockForBill((int) $bill->id);

        $entries = $this->buildVoucherEntries($bill, $warnings);
        [$debitTotal, $creditTotal, $balanced] = $this->sumEntries($entries);

        $voucherType = $this->findVoucherType();

        $status = 'READY';
        if ($bill->status === 'posted' || $existingVoucher !== null) {
            $status = 'ALREADY_POSTED';
        } elseif ($blockers !== []) {
            $status = 'BLOCKED';
        } elseif ($warnings !== []) {
            $status = 'WARNING';
        }

        $canPost = $bill->status === 'draft'
            && $existingVoucher === null
            && $blockers === [];

        return [
            'status' => $status,
            'document_type' => 'purchase_bill',
            'document_id' => (int) $bill->id,
            'mode' => $mode,
            'can_post' => $canPost,
            'blockers' => $blockers,
            'warnings' => $this->uniqueIssues($warnings),
            'idempotency' => [
                'existing_voucher' => $existingVoucher !== null,
                'existing_stock' => $existingStock,
                'existing_grn_stock' => $this->existingGrnStock($grnIds->all()),
                'existing_legacy_grn_voucher' => $this->existingLegacyGrnVoucher($grnIds->all()),
                'voucher_source_type' => PurchaseBillService::SOURCE_TYPE,
                'stock_reference_type' => PurchaseBillService::STOCK_REFERENCE_TYPE,
                'grn_stock_reference_type' => PurchaseBillService::GRN_STOCK_REFERENCE_TYPE,
            ],
            'stock_preview' => [
                'will_create_stock' => $mode === 'direct_bill'
                    && $bill->status === 'draft'
                    && ! $existingStock,
                'movement' => $mode === 'direct_bill' ? 'in' : null,
                'reference_type' => $mode === 'direct_bill' ? PurchaseBillService::STOCK_REFERENCE_TYPE : null,
                'reference_id' => $mode === 'direct_bill' ? (int) $bill->id : null,
                'reason' => $mode === 'direct_bill'
                    ? 'Direct bill (no GRN): stock is received by the bill.'
                    : 'GRN-linked bill: stock already received at GRN confirm.',
                'lines' => $this->stockPreviewLines($bill),
            ],
            'voucher_preview' => [
                'will_create_voucher' => $bill->status === 'draft' && $existingVoucher === null,
                'voucher_type' => $voucherType === null ? null : [
                    'id' => (int) $voucherType->id,
                    'name' => (string) $voucherType->name,
                ],
                'voucher_date' => $bill->bill_date?->format('Y-m-d'),
                'source_type' => PurchaseBillService::SOURCE_TYPE,
                'source_id' => (int) $bill->id,
                'entries' => $entries,
                'debit_total' => $debitTotal,
                'credit_total' => $creditTotal,
                'balanced' => $balanced,
            ],
            'supplier_balance_preview' => [
                'will_increase_payable' => $bill->status === 'draft' && $existingVoucher === null,
                'amount' => (int) $bill->grand_total,
            ],
        ];
    }

    /**
     * Row-locked, idempotent post. Draft → posted in one transaction.
     *
     * @return array{message: string, posting: array{voucher_id: int|null, stock_transaction_ids: array<int, int>}}
     */
    public function post(PurchaseBill $bill): array
    {
        return DB::connection('company')->transaction(function () use ($bill): array {
            $locked = $this->bills->lockBill($bill);

            if ($locked->status === 'cancelled') {
                abort(409, 'Cancelled purchase bills cannot be posted.');
            }

            $existing = $this->voucherPosting->existingFor(PurchaseBillService::SOURCE_TYPE, (int) $locked->id);

            if ($locked->status === 'posted' || $existing !== null) {
                return [
                    'message' => 'Purchase bill already posted.',
                    'posting' => [
                        'voucher_id' => $existing?->id,
                        'stock_transaction_ids' => $this->existingStockIds((int) $locked->id),
                    ],
                ];
            }

            $preview = $this->preview($locked);

            if ($preview['blockers'] !== []) {
                abort(422, 'Purchase bill cannot be posted: '.$this->firstBlockerMessage($preview['blockers']));
            }

            $stockTransactionIds = [];

            if ($preview['stock_preview']['will_create_stock']) {
                $stockTransactionIds = $this->postDirectBillStock($locked);
            }

            $warnings = [];
            $entries = $this->buildVoucherEntries($locked, $warnings);

            if ($entries === []) {
                throw new RuntimeException('The purchase bill produced no voucher entries.');
            }

            $voucher = $this->voucherPosting->post([
                'number' => $this->voucherNumber($locked),
                'date' => $locked->bill_date?->format('Y-m-d') ?? now()->format('Y-m-d'),
                'voucher_type_id' => (int) $this->resolveVoucherType()->id,
                'narration' => 'Purchase bill '.$locked->bill_no,
                'reference' => $locked->bill_no,
                'source_type' => PurchaseBillService::SOURCE_TYPE,
                'source_id' => (int) $locked->id,
                'entries' => $entries,
            ]);

            $locked->status = 'posted';
            $locked->posted_by = $this->bills->actorId();
            $locked->posted_at = now();
            $locked->balance_amount = (int) $locked->grand_total - (int) $locked->paid_amount;
            $locked->save();

            return [
                'message' => 'Purchase bill posted.',
                'posting' => [
                    'voucher_id' => (int) $voucher->id,
                    'stock_transaction_ids' => $stockTransactionIds,
                ],
            ];
        });
    }

    /**
     * Build the balanced double-entry voucher preview lines.
     *
     * @param  array<int, array<string, mixed>>  $warnings
     * @return array<int, array{account_id: int, type: 'D'|'C', amount: int, narration: string}>
     */
    private function buildVoucherEntries(PurchaseBill $bill, array &$warnings = []): array
    {
        $claimable = (bool) ($bill->purchaseType?->vat_claimable ?? true);

        $purchaseAccount = $this->resolvePurchaseAccount($bill);
        $supplierAccount = $this->resolveSupplierAccount($bill);

        if ($purchaseAccount === null) {
            $warnings[] = $this->issue('purchase_account_missing', 'No purchase/expense account could be resolved.');
        }

        if ($supplierAccount === null) {
            $warnings[] = $this->issue('supplier_account_missing', 'No supplier payable account could be resolved.');
        }

        $net = (int) $bill->subtotal - (int) $bill->discount_total;
        $tax = (int) $bill->tax_total;
        $inputVatAccount = $claimable && $tax > 0 ? $this->resolveInputVatAccount() : null;

        if ($claimable && $tax > 0 && $inputVatAccount === null) {
            $warnings[] = $this->issue(
                'input_vat_account_missing',
                'No input VAT account could be resolved; VAT is posted to the purchase account.'
            );
        }

        $purchaseDebit = $net + ($claimable && $inputVatAccount !== null ? 0 : $tax);

        $entries = [];

        if ($purchaseDebit !== 0) {
            $entries[] = [
                'account_id' => (int) $purchaseAccount,
                'type' => 'D',
                'amount' => abs($purchaseDebit),
                'narration' => 'Purchase',
            ];
        }

        if ($claimable && $tax > 0 && $inputVatAccount !== null) {
            $entries[] = [
                'account_id' => (int) $inputVatAccount,
                'type' => 'D',
                'amount' => $tax,
                'narration' => 'Input VAT',
            ];
        }

        $sundryAccountCache = [];

        foreach ($bill->billSundries as $sundry) {
            $amount = (int) $sundry->amount;

            if ($amount === 0) {
                continue;
            }

            $cacheKey = (int) ($sundry->bill_sundry_type_id ?? 0);

            if (! array_key_exists($cacheKey, $sundryAccountCache)) {
                $sundryAccountCache[$cacheKey] = $this->resolveSundryAccount($sundry);
            }

            $accountId = $sundryAccountCache[$cacheKey];

            if ($accountId === null) {
                throw new RuntimeException(
                    "Bill sundry '{$sundry->label}' has no mapped account; map it before posting."
                );
            }

            $entries[] = [
                'account_id' => $accountId,
                'type' => $sundry->nature === 'deduction' ? 'C' : 'D',
                'amount' => abs($amount),
                'narration' => (string) $sundry->label,
            ];
        }

        if ((int) $bill->grand_total > 0 && $supplierAccount !== null) {
            $entries[] = [
                'account_id' => (int) $supplierAccount,
                'type' => 'C',
                'amount' => (int) $bill->grand_total,
                'narration' => 'Supplier payable',
            ];
        }

        return $entries;
    }

    /**
     * @param  array<int, array{account_id: int, type: string, amount: int, narration: string}>  $entries
     * @return array{0: int, 1: int, 2: bool}
     */
    private function sumEntries(array $entries): array
    {
        $debit = 0;
        $credit = 0;

        foreach ($entries as $entry) {
            $entry['type'] === 'D' ? $debit += $entry['amount'] : $credit += $entry['amount'];
        }

        return [$debit, $credit, $debit === $credit];
    }

    private function resolvePurchaseAccount(PurchaseBill $bill): ?int
    {
        return $this->companyAccountResolver->resolve(
            $bill->purchaseType?->default_company_account_id,
            ['PURCHASE', 'Purchase', 'LOCAL_TAXABLE_PURCHASE', 'Local Taxable Purchase', 'PURCHASE_ACCOUNT'],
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

    private function resolveSupplierAccount(PurchaseBill $bill): ?int
    {
        return $this->companyAccountResolver->resolve(
            $bill->supplier_account_id,
            ['SUNDRY_CREDITORS', 'Sundry Creditors', 'SUPPLIER_LEDGER', 'Supplier Ledger'],
            null
        );
    }

    private function resolveSundryAccount(BillSundry $sundry): ?int
    {
        $type = $sundry->billSundryType;

        return $this->companyAccountResolver->resolve(
            $type?->company_account_id,
            $type?->alias !== null ? [$type->alias] : [],
            null
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function stockPreviewLines(PurchaseBill $bill): array
    {
        return $bill->items->map(fn (PurchaseBillItem $item): array => [
            'item_id' => (int) $item->item_id,
            'item_variant_id' => $item->item_variant_id !== null ? (int) $item->item_variant_id : null,
            'item_unit_id' => $item->item_unit_id !== null ? (int) $item->item_unit_id : null,
            'quantity' => (float) $item->quantity,
            'branch_id' => (int) (config('tenant.branch_id') ?? 0),
            'company_id' => (int) (config('tenant.company_id') ?? 0),
            'fiscal_year_id' => (int) $bill->fiscal_year_id,
            'reference_type' => PurchaseBillService::STOCK_REFERENCE_TYPE,
            'reference_id' => (int) $bill->id,
        ])->all();
    }

    /**
     * Post stock IN for a direct (no-GRN) bill through the inventory write path.
     *
     * @return array<int, int>
     */
    private function postDirectBillStock(PurchaseBill $bill): array
    {
        $ids = [];

        foreach ($bill->items as $item) {
            $transaction = $this->stockMovement->postMovement([
                'type_code' => 'purchase_in',
                'fiscal_year_id' => $bill->fiscal_year_id,
                'branch_id' => config('tenant.branch_id'),
                'item_id' => $item->item_id,
                'item_variant_id' => $item->item_variant_id,
                'item_unit_id' => $item->item_unit_id,
                'quantity' => (float) $item->quantity,
                'unit_cost' => (int) $item->rate,
                'reference_type' => PurchaseBillService::STOCK_REFERENCE_TYPE,
                'reference_id' => (int) $bill->id,
                'reference_number' => $bill->bill_no,
                'transaction_date' => $bill->bill_date?->format('Y-m-d'),
                'created_by' => $this->bills->actorId(),
            ]);

            $ids[] = (int) $transaction->id;
        }

        return $ids;
    }

    private function existingStockForBill(int $billId): bool
    {
        return StockTransaction::query()
            ->where('reference_type', PurchaseBillService::STOCK_REFERENCE_TYPE)
            ->where('reference_id', $billId)
            ->exists();
    }

    /**
     * @return array<int, int>
     */
    private function existingStockIds(int $billId): array
    {
        return StockTransaction::query()
            ->where('reference_type', PurchaseBillService::STOCK_REFERENCE_TYPE)
            ->where('reference_id', $billId)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * @param  array<int, int|string>  $grnIds
     */
    private function existingGrnStock(array $grnIds): bool
    {
        if ($grnIds === []) {
            return false;
        }

        return StockTransaction::query()
            ->where('reference_type', PurchaseBillService::GRN_STOCK_REFERENCE_TYPE)
            ->whereIn('reference_id', array_map('intval', $grnIds))
            ->exists();
    }

    /**
     * @param  array<int, int|string>  $grnIds
     */
    private function existingLegacyGrnVoucher(array $grnIds): bool
    {
        if ($grnIds === []) {
            return false;
        }

        return Voucher::query()
            ->where('source_type', PurchaseBillService::GRN_VOUCHER_SOURCE_TYPE)
            ->whereIn('source_id', array_map('intval', $grnIds))
            ->exists();
    }

    /**
     * @param  Collection<int, PurchaseBillItem>  $items
     */
    private function resolveMode($items): string
    {
        if ($items->isEmpty()) {
            return 'unknown';
        }

        $withGrn = $items->filter(fn (PurchaseBillItem $item): bool => $item->good_receipt_note_id !== null
            || $item->good_receipt_item_id !== null);

        if ($withGrn->isEmpty()) {
            return 'direct_bill';
        }

        if ($withGrn->count() === $items->count()) {
            return 'bill_from_grn';
        }

        return 'mixed';
    }

    private function resolveVoucherType(): VoucherType
    {
        return $this->findVoucherType() ?? VoucherType::create([
            'code' => 'PUR',
            'name' => 'Purchase Voucher',
            'affects_inventory' => 'no',
            'affects_accounting' => 'yes',
            'is_active' => true,
        ]);
    }

    private function findVoucherType(): ?VoucherType
    {
        return VoucherType::query()
            ->where(function ($query): void {
                $query->where('code', 'PUR')->orWhere('name', 'Purchase Voucher');
            })
            ->first();
    }

    private function voucherNumber(PurchaseBill $bill): string
    {
        return 'PBV-'.str_pad((string) $bill->id, 8, '0', STR_PAD_LEFT);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function itemRows(PurchaseBill $bill): array
    {
        return $bill->items->map(fn (PurchaseBillItem $item): array => [
            'quantity' => $item->quantity,
            'rate' => $item->rate,
            'discount_amount' => $item->discount_amount,
            'tax_amount' => $item->tax_amount,
        ])->all();
    }

    /**
     * @param  array<string, mixed>  $recomputed
     */
    private function totalsMatch(PurchaseBill $bill, array $recomputed): bool
    {
        return (int) $bill->subtotal === $recomputed['subtotal']
            && (int) $bill->discount_total === $recomputed['discount_total']
            && (int) $bill->tax_total === $recomputed['tax_total']
            && (int) $bill->sundry_total === $recomputed['sundry_total']
            && (int) $bill->grand_total === $recomputed['grand_total'];
    }

    /**
     * @return array{code: string, message: string}
     */
    private function issue(string $code, string $message): array
    {
        return ['code' => $code, 'message' => $message];
    }

    /**
     * @param  array<int, array{code: string, message: string}>  $issues
     * @return array<int, array{code: string, message: string}>
     */
    private function uniqueIssues(array $issues): array
    {
        $unique = [];

        foreach ($issues as $issue) {
            $unique[$issue['code'].'|'.$issue['message']] = $issue;
        }

        return array_values($unique);
    }

    /**
     * @param  array<int, array{code: string, message: string}>  $blockers
     */
    private function firstBlockerMessage(array $blockers): string
    {
        return $blockers[0]['message'] ?? 'unknown reason';
    }
}
