<?php

namespace Ibiz\Modules\Purchase\Models;

use App\Models\User;
use App\Traits\CompanyScoped;
use Ibiz\Modules\Accounting\Models\Account;
use Ibiz\Modules\Billing\Models\BillSundry;
use Ibiz\Modules\Masters\Support\StampsMoneyPrecision;
use Ibiz\Modules\Setup\Models\Branch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PurchaseOrder extends Model
{
    use CompanyScoped, HasFactory, SoftDeletes, StampsMoneyPrecision;

    protected $fillable = [
        'po_number',
        'branch_id',
        'purchase_type_id',
        'supplier_account_id',
        'created_by_user_id',
        'order_date',
        'expected_delivery_date',
        'delivery_date',
        'status',
        'approval_status',
        'approved_by_user_id',
        'approved_at',
        'approval_notes',
        'notes',
        'terms_conditions',
        'subtotal',
        'tax_amount',
        'discount_amount',
        'shipping_cost',
        'total_amount',
        'currency_id',
        'currency_code',
        'amount_factor',
        'calculation_scale',
        'posting_scale',
        'rounding_method',
    ];

    protected $casts = [
        'order_date' => 'date',
        'expected_delivery_date' => 'date',
        'delivery_date' => 'date',
        'subtotal' => 'integer',
        'tax_amount' => 'integer',
        'discount_amount' => 'integer',
        'shipping_cost' => 'integer',
        'total_amount' => 'integer',
        'currency_id' => 'integer',
        'amount_factor' => 'integer',
        'calculation_scale' => 'integer',
        'posting_scale' => 'integer',
        'approved_at' => 'datetime',
    ];

    public function purchaseType(): BelongsTo
    {
        return $this->belongsTo(PurchaseType::class);
    }

    public function supplier(): BelongsTo
    {
        // Supplier ledger accounts live in the TENANT database, but this model
        // is CompanyScoped — eager-loading the relation would otherwise inherit
        // the company connection (Eloquent sets the related connection from the
        // parent). Bind the related query to the tenant/default connection that
        // is active during a company request.
        $related = (new Account)->setConnection(config('database.default'));

        return new BelongsTo($related->newQuery(), $this, 'supplier_account_id', 'id', 'supplier');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    public function purchaseOrderItems(): HasMany
    {
        return $this->items();
    }

    public function goodReceiptNotes(): HasMany
    {
        return $this->hasMany(GoodReceiptNote::class);
    }

    public function billSundries(): MorphMany
    {
        return $this->morphMany(BillSundry::class, 'document');
    }
}
