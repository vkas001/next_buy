<?php

namespace Ibiz\Modules\Inventory\Models\Item;

use App\Traits\CompanyScoped;
use Database\Factories\Tenant\Inventory\Item\VariantAttributeValueFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VariantAttributeValue extends Model
{
    /** @use HasFactory<VariantAttributeValueFactory> */
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'variant_attribute_id',
        'value',
        'label',
        'slug',
        'color_hex',
        'sort_weight',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_weight' => 'integer',
        'sort_order' => 'integer',
    ];

    public function variantAttribute(): BelongsTo
    {
        return $this->belongsTo(VariantAttribute::class);
    }
}
