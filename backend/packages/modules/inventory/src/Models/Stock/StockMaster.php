<?php

namespace Ibiz\Modules\Inventory\Models\Stock;

use App\Traits\CompanyScoped;
use Database\Factories\Tenant\Stock\StockMasterFactory;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Ibiz\Modules\Inventory\Models\Item\ItemVariant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockMaster extends Model
{
    /** @use HasFactory<StockMasterFactory> */
    use CompanyScoped, HasFactory;

    protected static function booted(): void
    {
        static::deleting(function () {
            abort(409, 'Stock master records cannot be deleted. Adjust stock via transactions instead.');
        });
    }

    protected $fillable = [
        'branch_id',
        'item_id',
        'item_variant_id',
        'opening_quantity',
        'opening_value',
        'current_quantity',
        'item_unit_id',
        'reserved_quantity',
        'available_quantity',
        'unit_quantity',
        'average_cost',
        'last_purchase_cost',
        'minimum_stock_level',
        'maximum_stock_level',
        'stock_status',
        'reorder_level',
    ];

    protected $casts = [
        'opening_quantity' => 'decimal:3',
        'opening_value' => 'integer',
        'current_quantity' => 'decimal:3',
        'reserved_quantity' => 'decimal:3',
        'available_quantity' => 'decimal:3',
        'unit_quantity' => 'decimal:3',
        'average_cost' => 'integer',
        'last_purchase_cost' => 'integer',
        'minimum_stock_level' => 'decimal:3',
        'maximum_stock_level' => 'decimal:3',
        'reorder_level' => 'decimal:3',
    ];

    /**
     * StockMaster belongs to an item
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * StockMaster belongs to an item unit
     */
    public function itemUnit(): BelongsTo
    {
        return $this->belongsTo(ItemUnit::class);
    }

    public function itemVariant(): BelongsTo
    {
        return $this->belongsTo(ItemVariant::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(StockBatch::class, 'batch_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ItemUnit::class, 'item_unit_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(StockTransaction::class);
    }
}
