<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Models;

use App\Traits\CompanyScoped;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The frozen per-line split of a landed cost (written at GRN confirm).
 */
class PurchaseLandedCostAllocation extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'purchase_landed_cost_id',
        'good_receipt_item_id',
        'item_id',
        'basis_amount',
        'allocated_amount',
    ];

    protected $casts = [
        'basis_amount' => 'integer',
        'allocated_amount' => 'integer',
    ];

    public function landedCost(): BelongsTo
    {
        return $this->belongsTo(PurchaseLandedCost::class, 'purchase_landed_cost_id');
    }

    public function goodReceiptItem(): BelongsTo
    {
        return $this->belongsTo(GoodReceiptItem::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
