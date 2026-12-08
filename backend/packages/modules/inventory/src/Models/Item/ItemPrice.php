<?php

namespace Ibiz\Modules\Inventory\Models\Item;

use App\Models\User;
use App\Traits\CompanyScoped;
use Database\Factories\Tenant\Inventory\Item\ItemPriceFactory;
use Ibiz\Modules\Masters\Models\TaxCategory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ItemPrice extends Model
{
    /** @use HasFactory<ItemPriceFactory> */
    use CompanyScoped, HasFactory;

    use SoftDeletes;

    protected $fillable = [
        'item_id',
        'item_variant_id',
        'item_unit_id',
        'price_tier_id',
        'price_list_id',
        'purchase_price',
        'sale_price',
        'mrp',
        'min_sale_price',
        'max_discount_percent',
        'max_discount_amount',
        'min_quantity',
        'max_quantity',
        'is_tax_inclusive',
        'tax_category_id',
        'valid_from',
        'valid_to',
        'priority',
        'is_active',
        'created_by_user_id',
        'updated_by_user_id',
    ];

    protected $casts = [
        'valid_from' => 'date',
        'valid_to' => 'date',
        'is_active' => 'boolean',
        'is_tax_inclusive' => 'boolean',
        'purchase_price' => 'integer',
        'sale_price' => 'integer',
        'mrp' => 'integer',
        'min_sale_price' => 'integer',
        'max_discount_percent' => 'decimal:2',
        'max_discount_amount' => 'integer',
        'min_quantity' => 'decimal:3',
        'max_quantity' => 'decimal:3',
        'priority' => 'integer',
        'created_by_user_id' => 'integer',
        'updated_by_user_id' => 'integer',
    ];

    public function item()
    {
        return $this->belongsTo(Item::class);
    }

    public function itemVariant(): BelongsTo
    {
        return $this->belongsTo(ItemVariant::class);
    }

    public function itemUnit()
    {
        return $this->belongsTo(ItemUnit::class);
    }

    public function priceTier()
    {
        return $this->belongsTo(PriceTier::class);
    }

    public function priceList()
    {
        return $this->belongsTo(PriceList::class);
    }

    public function taxCategory(): BelongsTo
    {
        return $this->belongsTo(TaxCategory::class, 'tax_category_id');
    }

    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function updatedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }
}
