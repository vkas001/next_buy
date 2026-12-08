<?php

namespace Ibiz\Modules\Inventory\Models\Item;

use App\Traits\CompanyScoped;
use App\Traits\HasTenantMedia;
use Database\Factories\Tenant\Inventory\Item\ItemTypeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\HasMedia;

class ItemType extends Model implements HasMedia
{
    /** @use HasFactory<ItemTypeFactory> */
    use CompanyScoped, HasFactory, HasTenantMedia, SoftDeletes;

    protected $fillable = [
        'name',
        'slug',
        'code',
        'description',
        'has_variants',
        'has_attributes',
        'track_inventory',
        'has_serial_numbers',
        'has_expiry',
        'has_batches',
        'is_physical',
        'pricing_type',
        'icon',
        'color',
        'default_view',
        'requires_approval',
        'requires_quality_check',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'has_variants' => 'boolean',
        'has_attributes' => 'boolean',
        'track_inventory' => 'boolean',
        'has_serial_numbers' => 'boolean',
        'has_expiry' => 'boolean',
        'has_batches' => 'boolean',
        'is_physical' => 'boolean',
        'requires_approval' => 'boolean',
        'requires_quality_check' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(Item::class);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('image')
            ->singleFile()
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp', 'image/svg+xml']);
    }

    public function registerMediaConversions($media = null): void
    {
        $this->addMediaConversion('thumb')
            ->width(200)
            ->height(200)
            ->sharpen(10)
            ->performOnCollections('image');
    }
}
