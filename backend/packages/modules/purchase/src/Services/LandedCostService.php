<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Services;

use App\Services\Accounting\VoucherPostingService;
use Ibiz\Modules\Accounting\Models\Voucher\VoucherType;
use Ibiz\Modules\Masters\Support\MoneyPrecision;
use Ibiz\Modules\Purchase\Exceptions\PurchaseBlockerException;
use Ibiz\Modules\Purchase\Models\GoodReceiptItem;
use Ibiz\Modules\Purchase\Models\GoodReceiptNote;
use Ibiz\Modules\Purchase\Models\PurchaseLandedCost;
use Ibiz\Modules\Purchase\Support\CompanyAccountResolver;
use Illuminate\Support\Collection;

/**
 * Landed costs (freight / duty / insurance) for a GRN.
 *
 * Design §15 (inventory §15.4): a landed cost is allocated over the GRN's
 * accepted lines, then folded into the item unit cost through the inventory
 * write path — the effective unit cost passed to the GRN's `purchase_in`
 * movement is `base + allocated / accepted`, so the weighted average picks the
 * landed cost up with no extra quantity. Each cost posts one balanced voucher
 * (DR capitalised-stock / direct-expense account, CR supplier payable) through
 * the single posting kernel. Money is integer minor units.
 *
 * Two phases so a failed GRN confirm cannot leave an orphan voucher: `plan()`
 * computes the split only, then `commit()` persists the split rows and posts
 * the vouchers once the stock movements have succeeded.
 *
 * A landed cost must be entered on the GRN before confirm; post-receipt
 * revaluation of already-received stock is not supported by the movement
 * service — deferred.
 */
final class LandedCostService
{
    public const SOURCE_TYPE = 'purchase_landed_cost';

    public const REVERSAL_SOURCE_TYPE = 'purchase_landed_cost_reversal';

    /** Quantity scale used to express a quantity basis as an integer. */
    private const QUANTITY_SCALE = 1000;

    public function __construct(
        protected VoucherPostingService $voucherPosting,
        protected CompanyAccountResolver $companyAccountResolver,
    ) {}

    /**
     * Replace the draft landed costs of a GRN from its payload.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    public function sync(GoodReceiptNote $grn, array $rows, ?int $userId): void
    {
        $grn->landedCosts()->delete();

        foreach ($rows as $row) {
            $amount = (int) ($row['amount'] ?? 0);

            if ($amount <= 0 || empty($row['name'])) {
                continue;
            }

            $grn->landedCosts()->create([
                'name' => (string) $row['name'],
                'code' => $row['code'] ?? null,
                'amount' => $amount,
                'allocation_basis' => $row['allocation_basis'] ?? 'value',
                'company_account_id' => $row['company_account_id'] ?? null,
                'supplier_account_id' => $row['supplier_account_id'] ?? null,
                'status' => 'draft',
                'created_by_user_id' => $userId,
                'notes' => $row['notes'] ?? null,
            ]);
        }
    }

    /**
     * Compute the per-line split of every draft landed cost (no writes).
     *
     * @return array{
     *     per_line: array<int, int>,
     *     costs: array<int, array{cost: PurchaseLandedCost, splits: array<int, array{good_receipt_item_id: int, item_id: int, basis: int, allocated: int}>}>
     * }
     */
    public function plan(GoodReceiptNote $grn): array
    {
        $empty = ['per_line' => [], 'costs' => []];

        $costs = $grn->landedCosts()->where('status', 'draft')->get();

        if ($costs->isEmpty()) {
            return $empty;
        }

        $items = $grn->items()->get()
            ->filter(fn (GoodReceiptItem $item): bool => (float) $item->quantity_accepted > 0)
            ->values();

        if ($items->isEmpty()) {
            return $empty;
        }

        $perLine = [];
        $planned = [];

        foreach ($costs as $cost) {
            $splits = $this->allocate((int) $cost->amount, (string) $cost->allocation_basis, $items);

            foreach ($splits as $split) {
                $perLine[$split['good_receipt_item_id']] =
                    ($perLine[$split['good_receipt_item_id']] ?? 0) + $split['allocated'];
            }

            $planned[] = ['cost' => $cost, 'splits' => $splits];
        }

        return ['per_line' => $perLine, 'costs' => $planned];
    }

    /**
     * Persist the split rows and post one voucher per planned landed cost.
     *
     * @param  array{per_line: array<int, int>, costs: array<int, array{cost: PurchaseLandedCost, splits: array<int, array<string, int>>}>}  $plan
     * @return array<int, int> posted voucher ids
     */
    public function commit(GoodReceiptNote $grn, array $plan, ?int $userId): array
    {
        $voucherIds = [];

        foreach ($plan['costs'] ?? [] as $entry) {
            $cost = $entry['cost'];
            $amount = (int) $cost->amount;

            foreach ($entry['splits'] as $split) {
                $cost->allocations()->create([
                    'good_receipt_item_id' => $split['good_receipt_item_id'],
                    'item_id' => $split['item_id'],
                    'basis_amount' => $split['basis'],
                    'allocated_amount' => $split['allocated'],
                ]);
            }

            $voucherIds[] = $this->postVoucher($cost, $grn, $amount);

            $cost->status = 'posted';
            $cost->posted_at = now();
            $cost->save();
        }

        return $voucherIds;
    }

    /**
     * Reverse the posted landed-cost vouchers when a confirmed GRN is cancelled.
     *
     * @return array<int, int>
     */
    public function reverse(GoodReceiptNote $grn): array
    {
        $voucherIds = [];

        foreach ($grn->landedCosts()->where('status', 'posted')->get() as $cost) {
            $amount = (int) $cost->amount;
            $debit = $this->companyAccountResolver->resolve(
                $cost->company_account_id,
                $this->debitHints(),
                '%inventory%'
            );
            $credit = $this->resolveCreditAccount($cost, $grn, false);

            if ($amount <= 0 || $debit === null || $credit === null) {
                continue;
            }

            $voucher = $this->voucherPosting->post([
                'number' => 'PLCR-'.str_pad((string) $cost->id, 8, '0', STR_PAD_LEFT),
                'date' => now()->format('Y-m-d'),
                'voucher_type_id' => (int) $this->resolveVoucherType()->id,
                'narration' => 'Reversal of landed cost '.$cost->name,
                'reference' => $grn->grn_number,
                'source_type' => self::REVERSAL_SOURCE_TYPE,
                'source_id' => (int) $cost->id,
                'entries' => [
                    ['account_id' => $credit, 'type' => 'D', 'amount' => $amount, 'narration' => 'Supplier payable reversed'],
                    ['account_id' => $debit, 'type' => 'C', 'amount' => $amount, 'narration' => 'Landed cost reversed'],
                ],
            ]);

            $cost->status = 'cancelled';
            $cost->save();

            $voucherIds[] = (int) $voucher->id;
        }

        return $voucherIds;
    }

    /**
     * Spread a landed cost across the accepted lines, by line value (minor
     * units) or quantity, with the remainder pushed onto the last line so the
     * allocations sum exactly to the cost amount.
     *
     * @param  Collection<int, GoodReceiptItem>  $items
     * @return array<int, array{good_receipt_item_id: int, item_id: int, basis: int, allocated: int}>
     */
    private function allocate(int $amount, string $basis, Collection $items): array
    {
        $basisValues = [];

        foreach ($items as $item) {
            $basisValues[(int) $item->id] = $basis === 'quantity'
                ? (int) round((float) $item->quantity_accepted * self::QUANTITY_SCALE)
                : MoneyPrecision::multiplyByQuantity((int) $item->unit_cost, $item->quantity_accepted);
        }

        if (array_sum($basisValues) <= 0) {
            $basisValues = array_map(fn (): int => 1, $basisValues);
        }

        $totalBasis = array_sum($basisValues);
        $lastId = array_key_last($basisValues);
        $rows = [];
        $allocated = 0;

        foreach ($items as $item) {
            $itemId = (int) $item->id;
            $value = $basisValues[$itemId];

            $share = $itemId === $lastId
                ? $amount - $allocated
                : (int) round($amount * $value / $totalBasis);

            $allocated += $share;

            $rows[] = [
                'good_receipt_item_id' => $itemId,
                'item_id' => (int) $item->item_id,
                'basis' => (int) $value,
                'allocated' => $share,
            ];
        }

        return $rows;
    }

    private function postVoucher(PurchaseLandedCost $cost, GoodReceiptNote $grn, int $amount): int
    {
        $debit = $this->companyAccountResolver->resolve($cost->company_account_id, $this->debitHints(), '%inventory%');

        if ($debit === null) {
            throw new PurchaseBlockerException(
                'landed_cost_account_missing',
                "No stock/landed-cost account could be resolved for '{$cost->name}'."
            );
        }

        $credit = $this->resolveCreditAccount($cost, $grn, true);

        $voucher = $this->voucherPosting->post([
            'number' => 'PLC-'.str_pad((string) $cost->id, 8, '0', STR_PAD_LEFT),
            'date' => $grn->receipt_date?->format('Y-m-d') ?? now()->format('Y-m-d'),
            'voucher_type_id' => (int) $this->resolveVoucherType()->id,
            'narration' => 'Landed cost '.$cost->name.' for '.$grn->grn_number,
            'reference' => $grn->grn_number,
            'source_type' => self::SOURCE_TYPE,
            'source_id' => (int) $cost->id,
            'entries' => [
                ['account_id' => $debit, 'type' => 'D', 'amount' => $amount, 'narration' => $cost->name],
                ['account_id' => $credit, 'type' => 'C', 'amount' => $amount, 'narration' => 'Supplier payable'],
            ],
        ]);

        return (int) $voucher->id;
    }

    /**
     * @return array<int, string>
     */
    private function debitHints(): array
    {
        return ['INVENTORY_STOCK', 'Inventory / Stock', '1140', 'FREIGHT_INWARD', 'Freight Inward', '5.4.1'];
    }

    private function resolveCreditAccount(PurchaseLandedCost $cost, GoodReceiptNote $grn, bool $strict): ?int
    {
        $account = $this->companyAccountResolver->resolve(
            $cost->supplier_account_id ?? $grn->supplier_account_id,
            ['SUNDRY_CREDITORS', 'Sundry Creditors', 'SUPPLIER_LEDGER', 'Supplier Ledger'],
            'supplier%'
        );

        if ($account === null && $strict) {
            throw new PurchaseBlockerException(
                'supplier_account_missing',
                'No supplier payable account could be resolved for a landed cost.'
            );
        }

        return $account;
    }

    private function resolveVoucherType(): VoucherType
    {
        return VoucherType::query()
            ->where(function ($query): void {
                $query->where('code', 'PUR')->orWhere('name', 'Purchase Voucher');
            })
            ->first() ?? VoucherType::query()->firstOrCreate(
                ['code' => 'PUR'],
                [
                    'name' => 'Purchase Voucher',
                    'affects_inventory' => 'no',
                    'affects_accounting' => 'yes',
                    'is_active' => true,
                ]
            );
    }
}
