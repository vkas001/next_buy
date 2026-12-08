<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A landed-cost component (freight / duty / insurance) attached to a GRN.
 *
 * Money is integer minor units. Amounts are allocated across the GRN's accepted
 * lines and folded into the item unit cost by the stock movement at GRN confirm.
 */
class PurchaseLandedCost extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'good_receipt_note_id',
        'name',
        'code',
        'amount',
        'allocation_basis',
        'company_account_id',
        'supplier_account_id',
        'status',
        'posted_at',
        'created_by_user_id',
        'notes',
    ];

    protected $casts = [
        'amount' => 'integer',
        'company_account_id' => 'integer',
        'supplier_account_id' => 'integer',
        'posted_at' => 'datetime',
    ];

    public function goodReceiptNote(): BelongsTo
    {
        return $this->belongsTo(GoodReceiptNote::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PurchaseLandedCostAllocation::class);
    }
}
