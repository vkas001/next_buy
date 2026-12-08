<?php

namespace Ibiz\Modules\Inventory\Models\Item;

use App\Traits\CompanyScoped;
use Database\Factories\Tenant\Inventory\Item\ItemUnitFactory;
use Ibiz\Modules\Inventory\Models\Stock\StockMaster;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ItemUnit extends Model
{
    /** @use HasFactory<ItemUnitFactory> */
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'item_id',
        'name',
        'short_name',
        'conversion_factor',
        'is_main',
        'is_active',
        'category',
    ];

    protected $casts = [
        'conversion_factor' => 'decimal:10',
        'is_main' => 'boolean',
        'is_active' => 'boolean',
    ];

    protected static function boot()
    {
        parent::boot();

        static::saving(function ($itemUnit) {
            if ($itemUnit->is_main) {
                // Remove 'is_main' flag from all other units of this item
                static::where('item_id', $itemUnit->item_id)
                    ->where('id', '!=', $itemUnit->id)
                    ->update(['is_main' => false]);
            }
        });

        static::deleting(function ($itemUnit) {
            // Prevent deleting the main unit if other units exist
            if ($itemUnit->is_main) {
                $otherUnits = static::where('item_id', $itemUnit->item_id)
                    ->where('id', '!=', $itemUnit->id)
                    ->exists();

                if ($otherUnits) {
                    throw new \Exception('Cannot delete main unit. Set another unit as main first.');
                }
            }
        });
    }

    /**
     * ItemUnit belongs to an item
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * ItemUnit has many stock masters
     */
    public function stockMasters(): HasMany
    {
        return $this->hasMany(StockMaster::class);
    }

    public function scopeMain($query)
    {
        return $query->where('is_main', true);
    }
}
