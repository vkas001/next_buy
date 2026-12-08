<?php

namespace Ibiz\Modules\Purchase\Models;

use App\Models\User;
use App\Traits\CompanyScoped;
use Ibiz\Modules\Accounting\Models\Account;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Ibiz\Modules\Masters\Models\PaymentMethod;
use Ibiz\Modules\Masters\Support\StampsMoneyPrecision;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupplierPayment extends Model
{
    use CompanyScoped, HasFactory, StampsMoneyPrecision;

    protected $fillable = [
        'fiscal_year_id',
        'supplier_account_id',
        'payment_no',
        'payment_date',
        'payment_method_id',
        'cash_bank_account_id',
        'amount',
        'reference_no',
        'notes',
        'status',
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
        'payment_date' => 'date',
        'amount' => 'integer',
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
        // Supplier ledger accounts live in the TENANT database, but this model
        // is CompanyScoped — eager-loading the relation would otherwise inherit
        // the company connection. Bind the related query to the active
        // tenant/default connection.
        $related = (new Account)->setConnection(config('database.default'));

        return new BelongsTo($related->newQuery(), $this, 'supplier_account_id', 'id', 'supplier');
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    public function cashBankAccount(): BelongsTo
    {
        $related = (new Account)->setConnection(config('database.default'));

        return new BelongsTo($related->newQuery(), $this, 'cash_bank_account_id', 'id', 'cashBankAccount');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(SupplierPaymentAllocation::class);
    }

    public function purchaseBills(): BelongsToMany
    {
        return $this->belongsToMany(
            PurchaseBill::class,
            'supplier_payment_allocations',
            'supplier_payment_id',
            'purchase_bill_id'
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
}
