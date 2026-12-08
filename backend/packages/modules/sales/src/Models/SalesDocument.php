<?php

namespace Ibiz\Modules\Sales\Models;

use App\Models\Tenant\Document\DocumentPrintLog;
use App\Models\User;
use App\Support\Modules\ModuleEvents;
use App\Traits\CompanyScoped;
use App\Traits\HasTenantMedia;
use Ibiz\Contracts\Events\DocumentCreated;
use Ibiz\Contracts\Events\DocumentDeleted;
use Ibiz\Modules\Accounting\Models\CompanyAccount;
use Ibiz\Modules\Accounting\Models\Voucher\Voucher;
use Ibiz\Modules\Accounting\Models\Voucher\VoucherType;
use Ibiz\Modules\Billing\Models\BillSundry;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Ibiz\Modules\Masters\Support\StampsMoneyPrecision;
use Ibiz\Modules\Setup\Models\Branch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Schema;
use Spatie\MediaLibrary\HasMedia;

class SalesDocument extends Model implements HasMedia
{
    use CompanyScoped, HasFactory, HasTenantMedia, SoftDeletes, StampsMoneyPrecision;

    protected static function booted(): void
    {
        static::created(function (self $model): void {
            $companyId = ModuleEvents::activeCompanyId();
            if ($companyId === null) {
                return;
            }
            ModuleEvents::dispatch(new DocumentCreated(
                documentType: 'sales_document',
                documentId: (int) $model->getKey(),
                companyId: $companyId,
                data: [
                    'document_number' => $model->document_number,
                    'document_status' => $model->document_status,
                    'total_amount' => $model->total_amount,
                    'sales_document_type_id' => $model->sales_document_type_id,
                ],
            ));
        });

        static::deleted(function (self $model): void {
            $companyId = ModuleEvents::activeCompanyId();
            if ($companyId === null) {
                return;
            }
            ModuleEvents::dispatch(new DocumentDeleted(
                documentType: 'sales_document',
                documentId: (int) $model->getKey(),
                companyId: $companyId,
            ));
        });
    }

    protected $fillable = [
        'document_number',
        'fiscal_year_id',
        'branch_id',
        'account_id',
        'customer_id',
        'sales_person_id',
        'sales_document_type_id',
        'parent_document_id',
        'document_status',
        'document_date',
        'valid_until',
        'expected_delivery_date',
        'delivery_date',
        'invoice_date',
        'payment_terms',
        'credit_days',
        'due_date',
        'is_pos',
        'pos_terminal_id',
        'terminal_session_id',
        'cashier_name',
        'counter_number',
        'shipping_address',
        'billing_address',
        'delivery_person_name',
        'tracking_number',
        'subtotal',
        'tax_amount',
        'discount_amount',
        'bill_sundry_amount',
        'shipping_charge',
        'round_off',
        'total_amount',
        'amount_paid',
        'paid_amount',
        'reference_no',
        'series',
        'is_stock_reserved',
        'is_stock_deducted',
        'is_accounting_posted',
        'voucher_id',
        'promotion_id',
        'coupon_code',
        'created_by_user_id',
        'approved_by_user_id',
        'approved_at',
        'posted_at',
        'cancelled_at',
        'cancellation_reason',
        'notes',
        'terms_conditions',
        'currency_id',
        'currency_code',
        'amount_factor',
        'calculation_scale',
        'posting_scale',
        'rounding_method',
    ];

    protected $appends = [
        'payment_status',
        'print_count',
        'stored_document_status',
        'effective_status',
        'is_cancelled',
        'return_status',
        'returned_amount',
    ];

    public function getStoredDocumentStatusAttribute(): string
    {
        return $this->document_status ?? 'draft';
    }

    public function getEffectiveStatusAttribute(): string
    {
        if ($this->cancelled_at !== null) {
            return 'cancelled';
        }

        if ($this->document_status === 'posted') {
            $returnedQty = (float) ($this->attributes['items_quantity_returned_sum']
                ?? ($this->relationLoaded('items') ? $this->items->sum('quantity_returned') : 0)
                ?? 0);
            $soldQty = (float) ($this->attributes['items_quantity_sum']
                ?? ($this->relationLoaded('items') ? $this->items->sum('quantity') : 0)
                ?? 0);
            if ($returnedQty > 0 && $returnedQty >= $soldQty && $soldQty > 0) {
                return 'fully_returned';
            }
            if ($returnedQty > 0) {
                return 'partially_returned';
            }
        }

        return $this->document_status ?? 'draft';
    }

    public function getIsCancelledAttribute(): bool
    {
        return $this->cancelled_at !== null;
    }

    public function getReturnStatusAttribute(): string
    {
        if ($this->cancelled_at !== null) {
            return 'full';
        }

        // Use withSum aggregates when available (e.g. list/index queries)
        $returnedQty = (float) ($this->attributes['items_quantity_returned_sum']
            ?? ($this->relationLoaded('items') ? $this->items->sum('quantity_returned') : 0)
            ?? 0);

        if ($returnedQty <= 0) {
            return 'none';
        }

        $soldQty = (float) ($this->attributes['items_quantity_sum']
            ?? ($this->relationLoaded('items') ? $this->items->sum('quantity') : 0)
            ?? 0);

        if ($soldQty > 0 && $returnedQty >= $soldQty) {
            return 'full';
        }

        return 'partial';
    }

    public function getReturnedAmountAttribute(): int
    {
        // Use withSum aggregate when available (list/index queries)
        if (array_key_exists('credit_notes_total_sum', $this->attributes)) {
            return (int) ($this->attributes['credit_notes_total_sum'] ?? 0);
        }

        // Fallback: use loaded relationship which avoids N+1 through eager loading
        if ($this->relationLoaded('creditNotes')) {
            $posted = $this->creditNotes->where('document_status', 'posted');

            return (int) $posted->sum('total_amount');
        }

        // Final fallback: direct query builder (should not happen for standard query paths)
        if (! Schema::hasTable('sales_documents')) {
            return 0;
        }
        try {
            return (int) $this->creditNotes()->where('document_status', 'posted')
                ->sum('total_amount');
        } catch (\Throwable) {
            return 0;
        }
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(self::class, 'parent_document_id');
    }

    public function getPrintCountAttribute(): int
    {
        if (! Schema::hasTable('document_print_logs')) {
            return 0;
        }

        return $this->printLogs()->count();
    }

    protected $casts = [
        'document_date' => 'date',
        'valid_until' => 'date',
        'expected_delivery_date' => 'date',
        'delivery_date' => 'date',
        'invoice_date' => 'date',
        'due_date' => 'date',
        'approved_at' => 'datetime',
        'posted_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'is_pos' => 'boolean',
        'terminal_session_id' => 'integer',
        'is_stock_reserved' => 'boolean',
        'is_stock_deducted' => 'boolean',
        'is_accounting_posted' => 'boolean',
        'credit_days' => 'integer',
        'subtotal' => 'integer',
        'tax_amount' => 'integer',
        'discount_amount' => 'integer',
        'bill_sundry_amount' => 'integer',
        'shipping_charge' => 'integer',
        'round_off' => 'integer',
        'total_amount' => 'integer',
        'amount_paid' => 'integer',
        'paid_amount' => 'integer',
        'currency_id' => 'integer',
        'amount_factor' => 'integer',
        'calculation_scale' => 'integer',
        'posting_scale' => 'integer',
    ];

    public function getPaymentStatusAttribute(): string
    {
        if ($this->cancelled_at !== null) {
            return 'reversed';
        }

        if ($this->document_status === 'cancelled') {
            return 'cancelled';
        }

        $total = (int) ($this->total_amount ?? 0);
        $paid = max(
            (int) ($this->paid_amount ?? 0),
            (int) ($this->amount_paid ?? 0)
        );

        if ($total <= 0) {
            return 'unpaid';
        }

        if ($paid <= 0) {
            return 'unpaid';
        }

        if ($paid >= $total) {
            return 'paid';
        }

        return 'partial';
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('attachments')
            ->acceptsMimeTypes([
                'application/pdf',
                'image/jpeg',
                'image/png',
                'image/webp',
                'text/plain',
                'text/csv',
                'application/msword',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/vnd.ms-excel',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
    }

    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class, 'fiscal_year_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(CompanyAccount::class, 'company_account_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(CompanyAccount::class, 'company_customer_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    /**
     * The table stores the customer bridge as `company_customer_id` (DB
     * isolation, no company_id column); the API contract names it
     * `customer_id`, so map the attribute both ways.
     */
    public function getCustomerIdAttribute(): ?int
    {
        $value = $this->attributes['company_customer_id'] ?? null;

        return $value === null ? null : (int) $value;
    }

    public function setCustomerIdAttribute(mixed $value): void
    {
        $this->attributes['company_customer_id'] = $value;
    }

    /**
     * The table stores the ledger bridge as `company_account_id`; the API
     * contract names it `account_id`, so map the attribute both ways.
     */
    public function getAccountIdAttribute(): ?int
    {
        $value = $this->attributes['company_account_id'] ?? null;

        return $value === null ? null : (int) $value;
    }

    public function setAccountIdAttribute(mixed $value): void
    {
        $this->attributes['company_account_id'] = $value;
    }

    public function salesPerson(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sales_person_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }

    public function parentDocument(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_document_id');
    }

    public function childDocuments(): HasMany
    {
        return $this->hasMany(self::class, 'parent_document_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SalesDocumentItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SalesPayment::class);
    }

    public function salesDocumentType(): BelongsTo
    {
        return $this->belongsTo(SalesDocumentType::class);
    }

    public function billSundries(): MorphMany
    {
        return $this->morphMany(BillSundry::class, 'document');
    }

    public function printLogs(): HasMany
    {
        return $this->hasMany(DocumentPrintLog::class, 'sales_document_id');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'voucher_id');
    }

    /**
     * Receipt Vouchers (RV) for payments recorded against this document.
     * Found via SalesPayment Ã¢â€ â€™ Voucher morph relationship.
     */
    public function receiptVouchers(): HasManyThrough
    {
        return $this->hasManyThrough(
            Voucher::class,
            SalesPayment::class,
            'sales_document_id',
            'source_id',
            'id',
            'id'
        )->where('vouchers.source_type', SalesPayment::class)
            ->whereHas('voucherType', fn ($q) => $q->whereIn('code', ['RV', 'REC']));
    }

    /**
     * Reversal vouchers (Credit Note / Sales Return) for this sales document.
     */
    public function reversalVouchers(): HasMany
    {
        $reversalTypeIds = VoucherType::withoutGlobalScope('tenant_filter')
            ->where('company_id', $this->company_id)
            ->whereIn('code', ['CN', 'CR', 'SR'])
            ->where('is_active', true)
            ->pluck('id');

        return $this->hasMany(Voucher::class, 'source_id', 'id')
            ->where('source_type', static::class)
            ->whereIn('voucher_type_id', $reversalTypeIds);
    }
}
