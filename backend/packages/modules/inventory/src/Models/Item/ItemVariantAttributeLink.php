<?php

namespace Ibiz\Modules\Inventory\Models\Item;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ItemVariantAttributeLink extends Model
{
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'item_variant_id',
        'variant_attribute_value_id',
        'variant_attribute_id',
    ];

    public function itemVariant(): BelongsTo
    {
        return $this->belongsTo(ItemVariant::class);
    }

    public function variantAttribute(): BelongsTo
    {
        return $this->belongsTo(VariantAttribute::class);
    }

    public function variantAttributeValue(): BelongsTo
    {
        return $this->belongsTo(VariantAttributeValue::class);
    }
}
