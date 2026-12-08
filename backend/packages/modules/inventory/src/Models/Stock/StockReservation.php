<?php

namespace Ibiz\Modules\Inventory\Models\Stock;

use App\Traits\CompanyScoped;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Ibiz\Modules\Inventory\Models\Item\ItemVariant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A branch-scoped stock reservation. Quantity is stored in the item's MAIN
 * unit. `status` is `active` until released (cancel/expiry) or consumed (post).
 */
class StockReservation extends Model
{
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'branch_id',
        'item_id',
        'item_variant_id',
        'item_unit_id',
        'quantity',
        'reference_type',
        'reference_id',
        'status',
        'released_at',
        'consumed_at',
        'created_by',
    ];

    protected $casts = [
        'quantity' => 'decimal:3',
        'released_at' => 'datetime',
        'consumed_at' => 'datetime',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function itemVariant(): BelongsTo
    {
        return $this->belongsTo(ItemVariant::class);
    }

    public function itemUnit(): BelongsTo
    {
        return $this->belongsTo(ItemUnit::class, 'item_unit_id');
    }
}
