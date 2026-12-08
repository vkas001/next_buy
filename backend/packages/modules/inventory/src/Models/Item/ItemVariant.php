<?php

namespace Ibiz\Modules\Inventory\Models\Item;

use App\Traits\CompanyScoped;
use App\Traits\HasTenantMedia;
use Ibiz\Modules\Inventory\Models\Stock\StockMaster;
use Ibiz\Modules\Masters\Models\TaxCategory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;
use Spatie\MediaLibrary\HasMedia;

class ItemVariant extends Model implements HasMedia
{
    protected static function scopeByBranch(): bool
    {
        return false;
    }

    use CompanyScoped, HasFactory, HasTenantMedia;

    protected $fillable = [
        'item_id',
        'tax_category_id',
        'sku',
        'barcode',
        'mpn',
        'attr_value_1',
        'attr_value_2',
        'attr_value_3',
        'variant_attributes',
        'variant_name',
        'weight',
        'length',
        'width',
        'height',
        'track_inventory',
        'min_stock_unit_id',
        'minimum_stock',
        'reorder_level',
        'reorder_quantity',
        'stock_status',
        'is_active',
        'is_default',
        'sort_order',
        'purchase_price',
        'sale_price',
        'mrp',
        'min_sale_price',
    ];

    protected $casts = [
        'variant_attributes' => 'array',
        'purchase_price' => 'integer',
        'sale_price' => 'integer',
        'mrp' => 'integer',
        'min_sale_price' => 'integer',
        'weight' => 'decimal:3',
        'length' => 'decimal:2',
        'width' => 'decimal:2',
        'height' => 'decimal:2',
        'track_inventory' => 'boolean',
        'minimum_stock' => 'decimal:3',
        'reorder_level' => 'integer',
        'reorder_quantity' => 'integer',
        'is_active' => 'boolean',
        'is_default' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function minStockUnit(): BelongsTo
    {
        return $this->belongsTo(ItemUnit::class, 'min_stock_unit_id');
    }

    public function getCurrentStockAttribute(): float
    {
        if (Schema::hasColumn('stock_masters', 'item_variant_id')) {
            return (float) StockMaster::query()
                ->where('item_id', $this->item_id)
                ->where('item_variant_id', $this->id)
                ->sum('current_quantity');
        }

        return (float) ($this->item?->stockMasters()->sum('current_quantity') ?? 0);
    }

    public function taxCategory(): BelongsTo
    {
        return $this->belongsTo(TaxCategory::class);
    }

    public function itemPrices(): HasMany
    {
        return $this->hasMany(ItemPrice::class, 'item_variant_id');
    }

    public function stockMasters(): HasMany
    {
        return $this->hasMany(StockMaster::class, 'item_variant_id');
    }

    public function attributeLinks(): HasMany
    {
        return $this->hasMany(ItemVariantAttributeLink::class);
    }

    public function variantAttributes(): BelongsToMany
    {
        return $this->belongsToMany(VariantAttribute::class, 'item_variant_attribute_links')
            ->using(ItemVariantAttributeLink::class)
            ->withPivot('variant_attribute_value_id')
            ->withTimestamps();
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('gallery')
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);

        $this->addMediaCollection('featured_image')
            ->singleFile()
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    public function registerMediaConversions($media = null): void
    {
        $this->addMediaConversion('thumb')
            ->width(200)
            ->height(200)
            ->sharpen(10)
            ->performOnCollections('gallery', 'featured_image');

        $this->addMediaConversion('preview')
            ->width(800)
            ->height(800)
            ->performOnCollections('gallery', 'featured_image');
    }
}
