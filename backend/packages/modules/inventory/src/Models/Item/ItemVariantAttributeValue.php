<?php

namespace Ibiz\Modules\Inventory\Models\Item;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ItemVariantAttributeValue extends Model
{
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'item_id',
        'variant_attribute_value_id',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function variantAttributeValue(): BelongsTo
    {
        return $this->belongsTo(VariantAttributeValue::class);
    }
}
