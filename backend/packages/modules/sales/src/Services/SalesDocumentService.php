<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Services;

use Ibiz\Modules\Inventory\Services\StockReservationService;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Ibiz\Modules\Masters\Support\MoneyPrecision;
use Ibiz\Modules\Sales\Models\SalesDocument;
use Ibiz\Modules\Sales\Models\SalesDocumentType;
use Ibiz\Modules\Sales\Support\SalesNumberAllocator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Sales document lifecycle + server-authoritative line math.
 *
 * Phase 1 keeps documents draft-only: `create` always forces `draft`, and
 * `update`/`delete` reject anything that is not a draft. Every monetary value
 * is recomputed here from quantity × unit_price (integer minor units / paisa);
 * client-supplied totals, status, number, stock flags and creator are never
 * trusted (skill D6).
 *
 * The document number is allocated server-side on create through
 * `SalesNumberAllocator` (sales.invoice / series `tax_invoice`), because the
 * `document_number` column is NOT NULL with a unique index.
 */
class SalesDocumentService
{
    private const NUMBERING_TYPE_KEY = 'sales.invoice';

    private const NUMBER_PREFIX = 'INV';

    private const DEFAULT_SERIES = 'tax_invoice';

    /** Source-document reference type used for stock reservations. */
    private const RESERVATION_REFERENCE_TYPE = 'sales_document';

    public function __construct(
        protected SalesNumberAllocator $numbers,
        protected StockReservationService $reservations,
    ) {}

    /**
     * Relations hydrated on every returned document.
     *
     * @return array<int, string>
     */
    private function relations(): array
    {
        return ['items', 'customer', 'salesDocumentType', 'branch'];
    }

    /**
     * Create a draft document and its lines inside one transaction.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<int, array<string, mixed>>  $items
     */
    public function create(array $attributes, array $items, int $createdByUserId): SalesDocument
    {
        return $this->transaction(function () use ($attributes, $items, $createdByUserId): SalesDocument {
            $sundries = is_array($attributes['sundries'] ?? null) ? $attributes['sundries'] : [];
            unset($attributes['sundries']);

            $attributes['document_status'] = 'draft';
            $attributes['created_by_user_id'] = $createdByUserId;
            $attributes['fiscal_year_id'] = $this->resolveFiscalYearId($attributes['fiscal_year_id'] ?? null);
            $attributes['series'] = $this->resolveSeries($attributes['series'] ?? null);

            $attributes['document_number'] = $this->numbers->allocate(
                self::NUMBERING_TYPE_KEY,
                self::NUMBER_PREFIX,
                $attributes['series'],
                SalesDocument::class,
                $attributes['fiscal_year_id'],
                'document_number',
            );

            $document = SalesDocument::create($attributes);

            $this->replaceItems($document, $items);
            $this->replaceSundries($document, $sundries);
            $this->recalculateTotals($document);
            $this->syncReservation($document);

            return $document->fresh($this->relations());
        });
    }

    /**
     * Replace a draft document's header + lines inside one transaction.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<int, array<string, mixed>>  $items
     */
    public function update(SalesDocument $document, array $attributes, array $items): SalesDocument
    {
        return $this->transaction(function () use ($document, $attributes, $items): SalesDocument {
            $locked = $this->lock($document);

            if ($locked->document_status !== 'draft') {
                throw ValidationException::withMessages([
                    'document_status' => ['Only draft sales documents can be edited.'],
                ]);
            }

            // Number / status / creator are server-owned and never client-set.
            unset($attributes['document_number'], $attributes['document_status'], $attributes['created_by_user_id']);

            $sundries = is_array($attributes['sundries'] ?? null) ? $attributes['sundries'] : null;
            unset($attributes['sundries']);

            $locked->fill($attributes)->save();

            $this->replaceItems($locked, $items);

            if ($sundries !== null) {
                $this->replaceSundries($locked, $sundries);
            }

            $this->recalculateTotals($locked);
            $this->syncReservation($locked);

            return $locked->fresh($this->relations());
        });
    }

    /**
     * Delete a draft document (draft-only guard, row-locked).
     */
    public function delete(SalesDocument $document): void
    {
        $this->transaction(function () use ($document): void {
            $locked = $this->lock($document);

            if ($locked->document_status !== 'draft') {
                throw ValidationException::withMessages([
                    'document_status' => ['Only draft sales documents can be deleted.'],
                ]);
            }

            $this->reservations->release(self::RESERVATION_REFERENCE_TYPE, (int) $locked->id);

            $locked->delete();
        });
    }

    /**
     * Convert a document into a new draft of a target type (quote → order →
     * challan → invoice), copying the header + lines and linking the parent.
     */
    public function convert(SalesDocument $source, int $targetTypeId, int $createdByUserId): SalesDocument
    {
        $source->loadMissing('items');

        if ((int) $source->sales_document_type_id === $targetTypeId) {
            throw ValidationException::withMessages([
                'sales_document_type_id' => ['The target document type must differ from the source.'],
            ]);
        }

        $attributes = [
            'sales_document_type_id' => $targetTypeId,
            'customer_id' => $source->customer_id,
            'account_id' => $source->account_id,
            'branch_id' => $source->branch_id,
            'sales_person_id' => $source->sales_person_id,
            'document_date' => now()->toDateString(),
            'reference_no' => $source->document_number,
            'parent_document_id' => $source->id,
            'payment_terms' => $source->payment_terms,
            'credit_days' => $source->credit_days,
            'billing_address' => $source->billing_address,
            'shipping_address' => $source->shipping_address,
            'notes' => $source->notes,
            'series' => $source->series,
        ];

        $items = $source->items->map(fn ($item): array => [
            'item_id' => $item->item_id,
            'item_variant_id' => $item->item_variant_id,
            'item_unit_id' => $item->item_unit_id,
            'description' => $item->description,
            'quantity' => $item->quantity,
            'unit_price' => $item->unit_price,
            'discount_type' => $item->discount_type,
            'discount_percent' => $item->discount_percent,
            'discount_amount' => $item->discount_amount,
            'tax_id' => $item->tax_id,
            'tax_percent' => $item->tax_percent,
            'cess_percent' => $item->cess_percent,
            'notes' => $item->notes,
        ])->all();

        return $this->create($attributes, $items, $createdByUserId);
    }

    /**
     * Preview the number the allocator would issue next for a document's
     * numbering context — never consumes the sequence.
     */
    public function previewNumber(SalesDocument $document): string
    {
        return $this->numbers->preview(
            self::NUMBERING_TYPE_KEY,
            self::NUMBER_PREFIX,
            $this->resolveSeries($document->series),
            SalesDocument::class,
            $document->fiscal_year_id === null ? null : (int) $document->fiscal_year_id,
            'document_number',
        );
    }

    /**
     * Persist the line set, recomputing each line's amounts server-side.
     *
     * `subtotal` and `total_amount` are DB generated columns, so they are never
     * written here — only the input amounts the generated columns derive from.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    private function replaceItems(SalesDocument $document, array $items): void
    {
        // Only drafts reach here, so no posted lines can exist.
        $document->items()->delete();

        foreach ($items as $index => $item) {
            $amounts = $this->lineAmounts($item);

            $document->items()->create([
                'line_no' => $item['line_no'] ?? ($index + 1),
                'item_id' => $item['item_id'],
                'item_variant_id' => $item['item_variant_id'] ?? null,
                'item_unit_id' => $item['item_unit_id'],
                'stock_batch_id' => $item['stock_batch_id'] ?? null,
                'description' => $item['description'] ?? null,
                'quantity' => $item['quantity'],
                'unit_price' => (int) $item['unit_price'],
                'discount_type' => $item['discount_type'] ?? 'percentage',
                'discount_percent' => $item['discount_percent'] ?? 0,
                'discount_amount' => $amounts['discount_amount'],
                'tax_id' => $item['tax_id'] ?? null,
                'tax_percent' => $item['tax_percent'] ?? 0,
                'tax_amount' => $amounts['tax_amount'],
                'cess_percent' => $item['cess_percent'] ?? 0,
                'cess_amount' => $amounts['cess_amount'],
                'net_amount' => $amounts['net_amount'],
                'notes' => $item['notes'] ?? null,
            ]);
        }
    }

    /**
     * Persist the document's bill-sundry rows (parity with purchase) and set
     * the header `bill_sundry_amount` to their net (additions − deductions).
     *
     * @param  array<int, array<string, mixed>>  $sundries
     */
    private function replaceSundries(SalesDocument $document, array $sundries): void
    {
        $net = 0;

        foreach (array_values($sundries) as $index => $sundry) {
            $amount = (int) ($sundry['amount'] ?? 0);
            $nature = strtolower((string) ($sundry['nature'] ?? 'addition')) === 'deduction' ? 'deduction' : 'addition';
            $net += $nature === 'deduction' ? -$amount : $amount;
        }

        // Billing is an optional module: only persist rows when its table is
        // installed. The header amount is always authoritative.
        if (Schema::connection('company')->hasTable('bill_sundries')) {
            $document->billSundries()->delete();

            foreach (array_values($sundries) as $index => $sundry) {
                $amount = (int) ($sundry['amount'] ?? 0);
                $nature = strtolower((string) ($sundry['nature'] ?? 'addition')) === 'deduction' ? 'deduction' : 'addition';

                $document->billSundries()->create([
                    'bill_sundry_type_id' => $sundry['bill_sundry_type_id'] ?? null,
                    'label' => (string) ($sundry['label'] ?? 'Sundry'),
                    'calc_type' => $sundry['calc_type'] ?? 'flat',
                    'apply_on' => $sundry['apply_on'] ?? 'taxable_amount',
                    'nature' => $nature,
                    'rate' => $sundry['rate'] ?? null,
                    'amount' => $amount,
                    'affects_tax_summary' => (bool) ($sundry['affects_tax_summary'] ?? false),
                    'sort_order' => (int) ($sundry['sort_order'] ?? $index),
                ]);
            }
        }

        $document->forceFill(['bill_sundry_amount' => $net])->save();
    }

    /**
     * Recompute the header totals from its persisted lines.
     */
    private function recalculateTotals(SalesDocument $document): void
    {
        $document->load('items');

        $subtotal = (int) $document->items->sum('subtotal');
        $discountAmount = (int) $document->items->sum('discount_amount');
        $taxAmount = (int) $document->items->sum('tax_amount');
        $shippingCharge = (int) ($document->shipping_charge ?? 0);
        $billSundryAmount = (int) ($document->bill_sundry_amount ?? 0);
        $roundOff = (int) ($document->round_off ?? 0);

        $document->forceFill([
            'subtotal' => $subtotal,
            'discount_amount' => $discountAmount,
            'tax_amount' => $taxAmount,
            'total_amount' => $subtotal - $discountAmount + $taxAmount + $shippingCharge + $billSundryAmount + $roundOff,
        ])->save();
    }

    /**
     * Re-sync the stock reservation for a document: release any prior
     * reservation, then reserve again when its document type is stock-reserving
     * (design §8). Draft reserving documents hold stock until they post.
     */
    private function syncReservation(SalesDocument $document): void
    {
        $referenceType = self::RESERVATION_REFERENCE_TYPE;

        $this->reservations->release($referenceType, (int) $document->id);

        $reserves = (bool) SalesDocumentType::query()
            ->whereKey($document->sales_document_type_id)
            ->value('reserve_stock');

        if (! $reserves) {
            if ((bool) $document->is_stock_reserved) {
                $document->forceFill(['is_stock_reserved' => false])->save();
            }

            return;
        }

        $lines = $document->items()->get()->map(fn ($item): array => [
            'item_id' => (int) $item->item_id,
            'item_variant_id' => $item->item_variant_id !== null ? (int) $item->item_variant_id : null,
            'item_unit_id' => $item->item_unit_id !== null ? (int) $item->item_unit_id : null,
            'quantity' => (float) $item->quantity,
        ])->all();

        $this->reservations->reserve(
            $lines,
            $referenceType,
            (int) $document->id,
            $document->branch_id !== null ? (int) $document->branch_id : null,
            $document->created_by_user_id !== null ? (int) $document->created_by_user_id : null,
        );

        $document->forceFill(['is_stock_reserved' => true])->save();
    }

    /**
     * Integer minor-unit line math (skill R58).
     *
     * @param  array<string, mixed>  $item
     * @return array{subtotal: int, discount_amount: int, tax_amount: int, cess_amount: int, net_amount: int}
     */
    private function lineAmounts(array $item): array
    {
        $subtotal = MoneyPrecision::multiplyByQuantity((int) $item['unit_price'], $item['quantity']);

        $discountType = $item['discount_type'] ?? 'percentage';

        $discountAmount = $discountType === 'fixed'
            ? (int) ($item['discount_amount'] ?? 0)
            : (int) round($subtotal * ((float) ($item['discount_percent'] ?? 0)) / 100);

        $discountAmount = max(0, min($discountAmount, $subtotal));

        $taxable = $subtotal - $discountAmount;
        $taxAmount = (int) round($taxable * ((float) ($item['tax_percent'] ?? 0)) / 100);
        $cessAmount = (int) round($taxable * ((float) ($item['cess_percent'] ?? 0)) / 100);

        return [
            'subtotal' => $subtotal,
            'discount_amount' => $discountAmount,
            'tax_amount' => $taxAmount,
            'cess_amount' => $cessAmount,
            'net_amount' => $subtotal - $discountAmount + $taxAmount + $cessAmount,
        ];
    }

    /**
     * Resolve the fiscal year: an explicit value wins, otherwise the active
     * (is_current) company fiscal year if the table exists, else null.
     */
    private function resolveFiscalYearId(mixed $provided): ?int
    {
        if ($provided !== null && $provided !== '') {
            return (int) $provided;
        }

        if (! Schema::connection('company')->hasTable('fiscal_years')) {
            return null;
        }

        $current = FiscalYear::query()->where('is_current', true)->value('id');

        return $current === null ? null : (int) $current;
    }

    private function resolveSeries(?string $series): string
    {
        $series = trim((string) $series);

        return $series === '' ? self::DEFAULT_SERIES : $series;
    }

    /**
     * Row-lock the document through the company connection (R4).
     */
    private function lock(SalesDocument $document): SalesDocument
    {
        return SalesDocument::query()
            ->whereKey($document->getKey())
            ->lockForUpdate()
            ->firstOrFail();
    }

    /**
     * Run a callback in a transaction on the document's (company) connection.
     */
    private function transaction(callable $callback): mixed
    {
        return DB::connection((new SalesDocument)->getConnectionName())->transaction($callback);
    }
}
