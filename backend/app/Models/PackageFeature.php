<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class PackageFeature extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'name',
        'category',
        'description',
        'is_core',
        'sort_order',
        'is_active',
    ];

    protected $casts = [

        'is_core' => 'boolean',
        'is_active' => 'boolean',
    ];

    /**
     * Get all packages that have this feature
     */
    public function packages(): BelongsToMany
    {
        return $this->belongsToMany(Package::class, 'package_feature_pivot')
            ->using(PackageFeaturePivot::class)
            ->withPivot('limits')
            ->withTimestamps();
    }

    /**
     * Scope for active features
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope for core features
     */
    public function scopeCore($query)
    {
        return $query->where('is_core', true);
    }

    /**
     * Scope by category
     */
    public function scopeByCategory($query, string $category)
    {
        return $query->where('category', $category);
    }
}
