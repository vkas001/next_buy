<?php

namespace Ibiz\Modules\Purchase\Models;

use App\Models\User;
use App\Traits\CompanyScoped;
use Ibiz\Modules\Accounting\Models\Account;
use Ibiz\Modules\Accounting\Models\Voucher\Voucher;
use Ibiz\Modules\Billing\Models\BillSundry;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Ibiz\Modules\Masters\Support\StampsMoneyPrecision;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class PurchaseReturn extends Model
{
    use CompanyScoped, HasFactory, StampsMoneyPrecision;

    protected $fillable = [
        'fiscal_year_id',
        'purchase_bill_id',
        'supplier_account_id',
        'return_number',
        'return_date',
        'supplier_note_number',
        'supplier_note_date',
        'reason',
        'reference_no',
        'narration',
        'reverse_tds',
        'tds_amount',
        'reversed_at',
        'reversed_by',
        'reversal_voucher_id',
        'reversal_reason',
        'status',
        'gross_amount',
        'discount_amount',
        'taxable_amount',
        'tax_amount',
        'bill_sundry_amount',
        'round_off',
        'grand_total',
        'voucher_id',
        'currency_id',
        'currency_code',
        'amount_factor',
        'calculation_scale',
        'posting_scale',
        'rounding_method',
        'created_by',
        'updated_by',
        'posted_by',
        'posted_at',
    ];

    protected $casts = [
        'return_date' => 'date',
        'supplier_note_date' => 'date',
        'posted_at' => 'datetime',
        'gross_amount' => 'integer',
        'discount_amount' => 'integer',
        'taxable_amount' => 'integer',
        'tax_amount' => 'integer',
        'bill_sundry_amount' => 'integer',
        'round_off' => 'integer',
        'grand_total' => 'integer',
        'reverse_tds' => 'boolean',
        'tds_amount' => 'integer',
        'currency_id' => 'integer',
        'amount_factor' => 'integer',
        'calculation_scale' => 'integer',
        'posting_scale' => 'integer',
    ];

    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class, 'fiscal_year_id');
    }

    public function purchaseBill(): BelongsTo
    {
        return $this->belongsTo(PurchaseBill::class);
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

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseReturnItem::class);
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }

    public function billSundries(): MorphMany
    {
        return $this->morphMany(BillSundry::class, 'document', 'document_type', 'document_id');
    }

    public function reversalVoucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'reversal_voucher_id');
    }

    public function reversedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }
}
