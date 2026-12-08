<?php

declare(strict_types=1);

namespace Ibiz\Modules\Cafe\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A single order line. `item_id` is a soft reference to an inventory item and
 * `menu_item_id` to the cafe menu item it was ordered from; `description`
 * snapshots the item name so the line stays readable. `unit_price_minor` is the
 * server-resolved base + modifier deltas. Quantity is decimal(19,3); money is
 * integer minor units.
 */
class CafeOrderLine extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'order_id',
        'item_id',
        'menu_item_id',
        'description',
        'quantity',
        'base_price_minor',
        'unit_price_minor',
        'amount_minor',
    ];

    protected $casts = [
        'order_id' => 'integer',
        'item_id' => 'integer',
        'menu_item_id' => 'integer',
        'quantity' => 'decimal:3',
        'base_price_minor' => 'integer',
        'unit_price_minor' => 'integer',
        'amount_minor' => 'integer',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(CafeOrder::class, 'order_id');
    }

    public function modifiers(): HasMany
    {
        return $this->hasMany(CafeOrderLineModifier::class, 'order_line_id');
    }
}
