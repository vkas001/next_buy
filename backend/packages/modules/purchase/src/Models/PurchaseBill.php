<?php

namespace Ibiz\Modules\Purchase\Models;

use App\Models\User;
use App\Traits\CompanyScoped;
use Ibiz\Modules\Accounting\Models\Account;
use Ibiz\Modules\Billing\Models\BillSundry;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Ibiz\Modules\Masters\Support\StampsMoneyPrecision;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class PurchaseBill extends Model
{
    use CompanyScoped, HasFactory, StampsMoneyPrecision;

    protected $fillable = [
        'fiscal_year_id',
        'supplier_account_id',
        'purchase_type_id',
        'bill_no',
        'supplier_bill_no',
        'bill_date',
        'due_date',
        'status',
        'source_type',
        'source_id',
        'subtotal',
        'discount_total',
        'tax_total',
        'sundry_total',
        'grand_total',
        'paid_amount',
        'balance_amount',
        'notes',
        'currency_id',
        'currency_code',
        'amount_factor',
        'calculation_scale',
        'posting_scale',
        'rounding_method',
        'created_by',
        'posted_by',
        'posted_at',
        'cancelled_by',
        'cancelled_at',
    ];

    protected $casts = [
        'bill_date' => 'date',
        'due_date' => 'date',
        'source_id' => 'integer',
        'subtotal' => 'integer',
        'discount_total' => 'integer',
        'tax_total' => 'integer',
        'sundry_total' => 'integer',
        'grand_total' => 'integer',
        'paid_amount' => 'integer',
        'balance_amount' => 'integer',
        'currency_id' => 'integer',
        'amount_factor' => 'integer',
        'calculation_scale' => 'integer',
        'posting_scale' => 'integer',
        'posted_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class, 'fiscal_year_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'supplier_account_id');
    }

    public function purchaseType(): BelongsTo
    {
        return $this->belongsTo(PurchaseType::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseBillItem::class);
    }

    public function billSundries(): MorphMany
    {
        return $this->morphMany(BillSundry::class, 'document');
    }

    public function paymentAllocations(): HasMany
    {
        return $this->hasMany(SupplierPaymentAllocation::class);
    }

    public function payments(): BelongsToMany
    {
        return $this->belongsToMany(
            SupplierPayment::class,
            'supplier_payment_allocations',
            'purchase_bill_id',
            'supplier_payment_id'
        )->withPivot('amount')->withTimestamps();
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }
}
