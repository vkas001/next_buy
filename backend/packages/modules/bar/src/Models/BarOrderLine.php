<?php

declare(strict_types=1);

namespace Ibiz\Modules\Bar\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A single order line. `item_id` is a soft reference to an inventory item;
 * `description` snapshots the item name so the line stays readable. Quantity
 * is decimal(19,3); money is integer minor units.
 */
class BarOrderLine extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'order_id',
        'item_id',
        'description',
        'quantity',
        'unit_price_minor',
        'amount_minor',
    ];

    protected $casts = [
        'order_id' => 'integer',
        'item_id' => 'integer',
        'quantity' => 'decimal:3',
        'unit_price_minor' => 'integer',
        'amount_minor' => 'integer',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(BarOrder::class, 'order_id');
    }
}
