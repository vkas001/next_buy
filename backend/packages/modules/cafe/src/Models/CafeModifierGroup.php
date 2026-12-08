<?php

declare(strict_types=1);

namespace Ibiz\Modules\Cafe\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A modifier group (milk, shots, syrup, ...). `selection_type` is
 * single|multiple; min/max restrict a multiple group.
 */
class CafeModifierGroup extends Model
{
    use CompanyScoped;

    public const SELECTION_SINGLE = 'single';

    public const SELECTION_MULTIPLE = 'multiple';

    /** @var array<int, string> */
    public const SELECTION_TYPES = [
        self::SELECTION_SINGLE,
        self::SELECTION_MULTIPLE,
    ];

    protected $fillable = [
        'name',
        'code',
        'selection_type',
        'is_required',
        'min_select',
        'max_select',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'is_required' => 'boolean',
        'min_select' => 'integer',
        'max_select' => 'integer',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function modifiers(): HasMany
    {
        return $this->hasMany(CafeModifier::class, 'modifier_group_id');
    }

    public function menuItems(): BelongsToMany
    {
        return $this->belongsToMany(
            CafeMenuItem::class,
            'cafe_menu_item_modifier_group',
            'modifier_group_id',
            'menu_item_id',
        );
    }
}
