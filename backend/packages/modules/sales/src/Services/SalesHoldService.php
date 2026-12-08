<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Services;

use App\Services\Accounting\VoucherPostingService;
use Ibiz\Modules\Accounting\Models\Voucher\VoucherType;
use Ibiz\Modules\Sales\Models\SalesDocument;
use Ibiz\Modules\Sales\Models\SalesDocumentHold;
use Ibiz\Modules\Sales\Support\SalesAccountResolver;
use Ibiz\Modules\Sales\Support\SalesNumberAllocator;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Held / suspended / layaway carts (retail plan P1).
 *
 * Park a cart (held) with an optional deposit → resume, convert to a draft
 * sales document, or cancel with a deposit refund. Money moves only through
 * the shared posting kernel (`VoucherPostingService`): a deposit posts DR cash
 * / CR `ADVANCE_FROM_CUSTOMERS` (a liability), and a refund reverses it
 * (DR advance / CR cash). Every value is integer minor units, and each posting
 * is idempotent through its `source_type` / `source_id`.
 */
final class SalesHoldService
{
    public const DEPOSIT_SOURCE_TYPE = 'sales_document_hold';

    public const REFUND_SOURCE_TYPE = 'sales_document_hold_refund';

    private const NUMBERING_TYPE_KEY = 'sales.hold';

    private const NUMBER_PREFIX = 'HOLD';

    private const DEFAULT_SERIES = 'hold';

    public function __construct(
        protected VoucherPostingService $voucherPosting,
        protected SalesAccountResolver $accountResolver,
        protected SalesNumberAllocator $numbers,
        protected SalesDocumentService $documents,
    ) {}

    /**
     * Park a cart, optionally taking a customer deposit.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<int, array<string, mixed>>  $items
     */
    public function create(array $attributes, array $items, int $userId): SalesDocumentHold
    {
        if ($items === []) {
            abort(422, 'A held cart needs at least one line.');
        }

        return $this->transaction(function () use ($attributes, $items, $userId): SalesDocumentHold {
            $deposit = (int) ($attributes['deposit_minor'] ?? 0);

            if ($deposit < 0) {
                abort(422, 'A hold deposit cannot be negative.');
            }

            $fiscalYearId = config('tenant.fiscal_year_id') === null
                ? null
                : (int) config('tenant.fiscal_year_id');

            $hold = new SalesDocumentHold;
            $hold->fill([
                'company_id' => config('tenant.company_id'),
                'branch_id' => $attributes['branch_id'] ?? config('tenant.branch_id'),
                'fiscal_year_id' => $attributes['fiscal_year_id'] ?? $fiscalYearId,
                'sales_document_type_id' => $attributes['sales_document_type_id'] ?? null,
                'company_customer_id' => $attributes['customer_id'] ?? null,
                'status' => SalesDocumentHold::STATUS_HELD,
                'deposit_minor' => $deposit,
                'pickup_on' => $attributes['pickup_on'] ?? null,
                'notes' => $attributes['notes'] ?? null,
                'created_by_user_id' => $userId,
                'payload' => [
                    'attributes' => $this->snapshotAttributes($attributes, $fiscalYearId),
                    'items' => array_values($items),
                ],
            ]);

            $hold->hold_number = $this->numbers->allocate(
                self::NUMBERING_TYPE_KEY,
                self::NUMBER_PREFIX,
                self::DEFAULT_SERIES,
                SalesDocumentHold::class,
                $hold->fiscal_year_id === null ? null : (int) $hold->fiscal_year_id,
                'hold_number',
            );

            $hold->save();

            if ($deposit > 0) {
                $this->postDeposit($hold, $deposit);
            }

            return $this->load($hold);
        });
    }

    /**
     * Pull a held cart back into the POS (held → resumed).
     */
    public function resume(SalesDocumentHold $hold): SalesDocumentHold
    {
        return $this->transaction(function () use ($hold): SalesDocumentHold {
            $locked = $this->lock($hold);

            if ($locked->status !== SalesDocumentHold::STATUS_HELD) {
                throw ValidationException::withMessages([
                    'status' => ['Only a held cart can be resumed.'],
                ]);
            }

            $locked->status = SalesDocumentHold::STATUS_RESUMED;
            $locked->save();

            return $this->load($locked);
        });
    }

    /**
     * Convert a held cart into a draft sales document from its snapshot.
     */
    public function convert(SalesDocumentHold $hold, int $salesDocumentTypeId, int $userId): SalesDocument
    {
        return $this->transaction(function () use ($hold, $salesDocumentTypeId, $userId): SalesDocument {
            $locked = $this->lock($hold);

            if (! $locked->isOpen()) {
                throw ValidationException::withMessages([
                    'status' => ['Only a held or resumed cart can be converted to a sale.'],
                ]);
            }

            $payload = $locked->payload ?? [];
            $items = is_array($payload['items'] ?? null) ? $payload['items'] : [];

            if ($items === []) {
                abort(422, 'The held cart has no lines to convert.');
            }

            $attributes = is_array($payload['attributes'] ?? null) ? $payload['attributes'] : [];
            $attributes['sales_document_type_id'] = $salesDocumentTypeId;
            $attributes['branch_id'] = $attributes['branch_id'] ?? $locked->branch_id;
            $attributes['customer_id'] = $attributes['customer_id'] ?? $locked->customer_id;
            $attributes['document_date'] = now()->toDateString();

            if (($attributes['notes'] ?? null) === null && $locked->notes !== null) {
                $attributes['notes'] = $locked->notes;
            }

            $document = $this->documents->create($attributes, $items, $userId);

            $locked->status = SalesDocumentHold::STATUS_CONVERTED;
            $locked->sales_document_id = (int) $document->id;
            $locked->converted_at = now();
            $locked->save();

            return $document;
        });
    }

    /**
     * Cancel a held cart, refunding any deposit (DR advance / CR cash).
     */
    public function cancel(SalesDocumentHold $hold, ?string $reason = null): SalesDocumentHold
    {
        return $this->transaction(function () use ($hold, $reason): SalesDocumentHold {
            $locked = $this->lock($hold);

            if ($locked->status === SalesDocumentHold::STATUS_CANCELLED) {
                return $this->load($locked);
            }

            if ($locked->status === SalesDocumentHold::STATUS_CONVERTED) {
                throw ValidationException::withMessages([
                    'status' => ['A cart that has been converted to a sale cannot be cancelled.'],
                ]);
            }

            if ((int) $locked->deposit_minor > 0
                && $this->voucherPosting->existingFor(self::REFUND_SOURCE_TYPE, (int) $locked->id) === null) {
                $this->postRefund($locked, (int) $locked->deposit_minor);
            }

            $locked->status = SalesDocumentHold::STATUS_CANCELLED;
            $locked->cancelled_at = now();
            $locked->cancellation_reason = $reason;
            $locked->save();

            return $this->load($locked);
        });
    }

    /**
     * Post the deposit: DR cash / CR Advance from Customers.
     */
    private function postDeposit(SalesDocumentHold $hold, int $amount): void
    {
        if ($amount <= 0) {
            return;
        }

        if ($this->voucherPosting->existingFor(self::DEPOSIT_SOURCE_TYPE, (int) $hold->id) !== null) {
            return;
        }

        $cash = $this->resolveCashAccount();
        $advance = $this->resolveAdvanceAccount();

        if ($cash === null || $advance === null) {
            abort(422, 'No cash or customer-advance account could be resolved for this hold deposit.');
        }

        $this->voucherPosting->post([
            'number' => 'HOLD-'.str_pad((string) $hold->id, 8, '0', STR_PAD_LEFT),
            'date' => now()->format('Y-m-d'),
            'voucher_type_id' => (int) $this->resolveVoucherType('RV', 'Receipt Voucher')->id,
            'narration' => 'Layaway deposit '.$hold->hold_number,
            'reference' => $hold->hold_number,
            'source_type' => self::DEPOSIT_SOURCE_TYPE,
            'source_id' => (int) $hold->id,
            'entries' => [
                ['account_id' => $cash, 'type' => 'D', 'amount' => $amount, 'narration' => 'Cash deposit'],
                ['account_id' => $advance, 'type' => 'C', 'amount' => $amount, 'narration' => 'Advance from Customers'],
            ],
        ]);
    }

    /**
     * Reverse the deposit on cancellation: DR Advance from Customers / CR cash.
     */
    private function postRefund(SalesDocumentHold $hold, int $amount): void
    {
        $cash = $this->resolveCashAccount();
        $advance = $this->resolveAdvanceAccount();

        if ($cash === null || $advance === null) {
            abort(422, 'No cash or customer-advance account could be resolved for this hold refund.');
        }

        $this->voucherPosting->post([
            'number' => 'HOLDR-'.str_pad((string) $hold->id, 8, '0', STR_PAD_LEFT),
            'date' => now()->format('Y-m-d'),
            'voucher_type_id' => (int) $this->resolveVoucherType('RV', 'Receipt Voucher')->id,
            'narration' => 'Layaway deposit refund '.$hold->hold_number,
            'reference' => $hold->hold_number,
            'source_type' => self::REFUND_SOURCE_TYPE,
            'source_id' => (int) $hold->id,
            'entries' => [
                ['account_id' => $advance, 'type' => 'D', 'amount' => $amount, 'narration' => 'Advance from Customers'],
                ['account_id' => $cash, 'type' => 'C', 'amount' => $amount, 'narration' => 'Cash refund'],
            ],
        ]);
    }

    /**
     * Header fields persisted with the snapshot so conversion can rebuild the
     * sale without re-entering it. Money/status/number stay server-owned.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function snapshotAttributes(array $attributes, ?int $fiscalYearId): array
    {
        return array_filter([
            'fiscal_year_id' => $attributes['fiscal_year_id'] ?? $fiscalYearId,
            'branch_id' => $attributes['branch_id'] ?? null,
            'customer_id' => $attributes['customer_id'] ?? null,
            'account_id' => $attributes['account_id'] ?? null,
            'sales_person_id' => $attributes['sales_person_id'] ?? null,
            'sales_document_type_id' => $attributes['sales_document_type_id'] ?? null,
            'series' => $attributes['series'] ?? null,
            'payment_terms' => $attributes['payment_terms'] ?? null,
            'reference_no' => $attributes['reference_no'] ?? null,
            'notes' => $attributes['notes'] ?? null,
        ], static fn ($value) => $value !== null);
    }

    private function resolveCashAccount(): ?int
    {
        return $this->accountResolver->resolve(null, ['CASH', 'Cash Account', 'BANK', 'Bank Account'], null);
    }

    private function resolveAdvanceAccount(): ?int
    {
        return $this->accountResolver->resolve(null, ['ADVANCE_FROM_CUSTOMERS', 'Advance from Customers'], null);
    }

    private function resolveVoucherType(string $code, string $name): VoucherType
    {
        $type = VoucherType::query()
            ->where(function ($query) use ($code, $name): void {
                $query->where('code', $code)->orWhere('name', $name);
            })
            ->first();

        return $type ?? VoucherType::query()->firstOrCreate(
            ['code' => $code],
            [
                'name' => $name,
                'affects_inventory' => 'no',
                'affects_accounting' => 'yes',
                'is_active' => true,
            ],
        );
    }

    private function lock(SalesDocumentHold $hold): SalesDocumentHold
    {
        return SalesDocumentHold::query()
            ->whereKey($hold->getKey())
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function load(SalesDocumentHold $hold): SalesDocumentHold
    {
        return $hold->fresh(['customer', 'salesDocument']);
    }

    private function transaction(callable $callback): mixed
    {
        return $this->connection()->transaction($callback);
    }

    private function connection(): Connection
    {
        return DB::connection('company');
    }
}
