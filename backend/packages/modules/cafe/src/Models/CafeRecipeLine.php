<?php

declare(strict_types=1);

namespace Ibiz\Modules\Cafe\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A recipe ingredient line. `quantity` is per one unit of the menu item.
 */
class CafeRecipeLine extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'recipe_id',
        'ingredient_item_id',
        'unit_id',
        'quantity',
    ];

    protected $casts = [
        'recipe_id' => 'integer',
        'ingredient_item_id' => 'integer',
        'unit_id' => 'integer',
        'quantity' => 'decimal:3',
    ];

    public function recipe(): BelongsTo
    {
        return $this->belongsTo(CafeRecipe::class, 'recipe_id');
    }
}
