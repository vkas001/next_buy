<?php

namespace Ibiz\Modules\Purchase\Models;

use App\Models\User;
use App\Traits\CompanyScoped;
use Ibiz\Modules\Accounting\Models\Account;
use Ibiz\Modules\Billing\Models\BillSundry;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class GoodReceiptNote extends Model
{
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'grn_number',
        'purchase_order_id',
        'supplier_account_id',
        'received_by_user_id',
        'receipt_date',
        'supplier_invoice_number',
        'supplier_invoice_date',
        'status',
        'notes',
    ];

    protected $casts = [
        'receipt_date' => 'date',
        'supplier_invoice_date' => 'date',
    ];

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'supplier_account_id');
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by_user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(GoodReceiptItem::class);
    }

    public function landedCosts(): HasMany
    {
        return $this->hasMany(PurchaseLandedCost::class);
    }

    public function billSundries(): MorphMany
    {
        return $this->morphMany(BillSundry::class, 'document');
    }
}
