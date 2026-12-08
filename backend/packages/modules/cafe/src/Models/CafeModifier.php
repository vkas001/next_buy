<?php

declare(strict_types=1);

namespace Ibiz\Modules\Cafe\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A modifier within a group. `price_delta_minor` is a signed minor-unit delta
 * added to the menu item base price.
 */
class CafeModifier extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'modifier_group_id',
        'name',
        'price_delta_minor',
        'is_default',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'modifier_group_id' => 'integer',
        'price_delta_minor' => 'integer',
        'is_default' => 'boolean',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function group(): BelongsTo
    {
        return $this->belongsTo(CafeModifierGroup::class, 'modifier_group_id');
    }
}
