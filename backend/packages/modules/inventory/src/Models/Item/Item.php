<?php

namespace Ibiz\Modules\Inventory\Models\Item;

use App\Traits\CompanyScoped;
use App\Traits\HasTenantMedia;
use Ibiz\Modules\Accounting\Models\ItemAccountMapping;
use Ibiz\Modules\Inventory\Models\Brand;
use Ibiz\Modules\Inventory\Models\Stock\StockMaster;
use Ibiz\Modules\Inventory\Models\Stock\StockPeriodBalance;
use Ibiz\Modules\Inventory\Models\Stock\StockTransaction;
use Ibiz\Modules\Inventory\Models\Stock\StockTransferItem;
use Ibiz\Modules\Masters\Models\TaxCategory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\HasMedia;

class Item extends Model implements HasMedia
{
    protected static function scopeByBranch(): bool
    {
        return false;
    }

    /**
     * Item.branch_id = null means all-branch visibility.
     * TenantScoped must not auto-fill null with context branch.
     */
    public function preservesExplicitNullBranchId(): bool
    {
        return true;
    }

    use CompanyScoped, HasFactory, HasTenantMedia;
    use SoftDeletes;

    protected $fillable = [
        'item_group_id',
        'brand_id',
        'name',
        'slug',
        'code',
        'description',
        'alias',
        'print_name',
        'item_type_id',
        'sku_prefix',
        'tax_category_id',
        'hsn_code',
        'standard_cost',
        'reorder_level',
        'track_inventory',
        'is_self_manufactured',
        'is_active',
        'metadata',
    ];

    protected $casts = [
        'standard_cost' => 'integer',
        'reorder_level' => 'integer',
        'track_inventory' => 'boolean',
        'is_self_manufactured' => 'boolean',
        'is_active' => 'boolean',
        'metadata' => 'array',
    ];

    protected $appends = [
        'barcode',
    ];

    public function itemGroup(): BelongsTo
    {
        return $this->belongsTo(ItemGroup::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function itemType(): BelongsTo
    {
        return $this->belongsTo(ItemType::class);
    }

    public function defaultUnit(): HasOne
    {
        return $this->hasOne(ItemUnit::class)->where('is_main', true);
    }

    public function taxCategory(): BelongsTo
    {
        return $this->belongsTo(TaxCategory::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ItemVariant::class);
    }

    public function itemPrices(): HasMany
    {
        return $this->hasMany(ItemPrice::class);
    }

    public function itemUnits(): HasMany
    {
        return $this->hasMany(ItemUnit::class);
    }

    public function stockMasters(): HasMany
    {
        return $this->hasMany(StockMaster::class);
    }

    public function stockPeriodBalances(): HasMany
    {
        return $this->hasMany(StockPeriodBalance::class);
    }

    public function stockTransactions(): HasMany
    {
        return $this->hasMany(StockTransaction::class);
    }

    public function variantAttributes(): HasMany
    {
        return $this->hasMany(ItemVariantAttribute::class, 'item_id');
    }

    public function variantAttributeValues(): HasMany
    {
        return $this->hasMany(ItemVariantAttributeValue::class, 'item_id');
    }

    public function stockTransferItems(): HasMany
    {
        return $this->hasMany(StockTransferItem::class);
    }

    public function itemAccountMappings(): HasMany
    {
        return $this->hasMany(ItemAccountMapping::class);
    }

    public function itemAccountMapping(): HasOne
    {
        return $this->hasOne(ItemAccountMapping::class);
    }

    public function getBarcodeAttribute(): ?string
    {
        return $this->code;
    }

    public function setBarcodeAttribute(string $value): void
    {
        $this->attributes['code'] = $value;
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeVisibleForBranch($query, ?int $branchId): void
    {
        if ($branchId === null) {
            return;
        }

        $query->where(function ($q) use ($branchId): void {
            $q->whereNull('branch_id')
                ->orWhere('branch_id', $branchId);
        });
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
