<?php

declare(strict_types=1);

namespace Ibiz\Modules\Cafe\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A sellable menu item. `item_id` is a soft reference to the inventory item the
 * sale line bills against; `base_price_minor` is the menu price before modifier
 * deltas. `station_id` routes the item's KOT.
 */
class CafeMenuItem extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'category_id',
        'station_id',
        'item_id',
        'name',
        'code',
        'description',
        'base_price_minor',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'category_id' => 'integer',
        'station_id' => 'integer',
        'item_id' => 'integer',
        'base_price_minor' => 'integer',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(CafeMenuCategory::class, 'category_id');
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(CafeStation::class, 'station_id');
    }

    public function modifierGroups(): BelongsToMany
    {
        return $this->belongsToMany(
            CafeModifierGroup::class,
            'cafe_menu_item_modifier_group',
            'menu_item_id',
            'modifier_group_id',
        );
    }

    public function recipe(): HasOne
    {
        return $this->hasOne(CafeRecipe::class, 'menu_item_id');
    }
}
