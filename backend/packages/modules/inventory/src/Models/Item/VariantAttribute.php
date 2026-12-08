<?php

namespace Ibiz\Modules\Inventory\Models\Item;

use App\Traits\CompanyScoped;
use Database\Factories\Tenant\Inventory\Item\VariantAttributeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VariantAttribute extends Model
{
    /** @use HasFactory<VariantAttributeFactory> */
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'code',
        'display_type',
        'is_color',
        'color_code_type',
        'is_required',
        'is_filterable',
        'sort_order',
    ];

    protected $casts = [
        'is_color' => 'boolean',
        'is_required' => 'boolean',
        'is_filterable' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function values(): HasMany
    {
        return $this->hasMany(VariantAttributeValue::class);
    }
}
