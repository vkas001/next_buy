<?php

namespace App\Models;

use App\Traits\HasCentralMedia;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\MediaLibrary\HasMedia;

class Package extends Model implements HasMedia
{
    use HasCentralMedia, HasFactory;

    protected $fillable = [
        'name',
        'display_name',
        'description',
        'price',
        'billing_cycle',
        'max_users',
        'max_companies',
        'max_storage_mb',
        'max_invoices_per_month',
        'max_clients',
        'features',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'features' => 'array',
        'is_active' => 'boolean',
        'price' => 'integer',
    ];

    /**
     * Get all tenants with this package
     */
    public function tenants(): HasMany
    {
        return $this->hasMany(Tenant::class);
    }

    /**
     * Get all features for this package
     */
    public function packageFeatures(): BelongsToMany
    {
        return $this->belongsToMany(PackageFeature::class, 'package_feature_pivot')
            ->using(PackageFeaturePivot::class)
            ->withPivot('limits')
            ->withTimestamps();
    }

    /**
     * Check if package has a specific feature
     */
    public function hasFeature(string $featureCode): bool
    {
        if ($this->packageFeatures()
            ->where('code', $featureCode)
            ->where('is_active', true)
            ->exists()) {
            return true;
        }

        // Core features are available to every package without an explicit
        // pivot attach (subscription-design §1.2).
        return PackageFeature::query()
            ->where('code', $featureCode)
            ->where('is_core', true)
            ->where('is_active', true)
            ->exists();
    }

    /**
     * Get feature limit for this package
     */
    public function getFeatureLimit(string $featureCode, ?string $limitKey = null)
    {
        $feature = $this->packageFeatures()
            ->where('code', $featureCode)
            ->first();

        if (! $feature) {
            return null;
        }

        if ($limitKey && isset($feature->pivot->limits[$limitKey])) {
            return $feature->pivot->limits[$limitKey];
        }

        return $feature->pivot->limits ?? null;
    }

    /**
     * Scope for active packages
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope for ordered packages
     */
    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('price');
    }

    /**
     * Register media collections for Package
     */
    public function registerMediaCollections(): void
    {

        $this->addMediaCollection('logo')
            ->singleFile()
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/svg+xml', 'image/webp']);

        $this->addMediaCollection('banner')
            ->singleFile()
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);

        $this->addMediaCollection('screenshots')
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    /**
     * Register media conversions
     */
    public function registerMediaConversions($media = null): void
    {
        $this->addMediaConversion('thumb')
            ->width(150)
            ->height(150)
            ->sharpen(10);

        $this->addMediaConversion('medium')
            ->width(400)
            ->height(400);
    }
}
