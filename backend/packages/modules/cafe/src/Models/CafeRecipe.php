<?php

declare(strict_types=1);

namespace Ibiz\Modules\Cafe\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A recipe (bill of materials) for a menu item: ingredient depletion on sale.
 */
class CafeRecipe extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'menu_item_id',
        'name',
        'is_active',
    ];

    protected $casts = [
        'menu_item_id' => 'integer',
        'is_active' => 'boolean',
    ];

    public function menuItem(): BelongsTo
    {
        return $this->belongsTo(CafeMenuItem::class, 'menu_item_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(CafeRecipeLine::class, 'recipe_id');
    }
}
