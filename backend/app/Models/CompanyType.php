<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Central canonical company type (industry profile). The platform-defined
 * taxonomy that drives the tenant `company_categories` catalog and the
 * type→module bundle (`module_categories`). `bundle_version` bumps when the
 * bundle changes so it can be applied to existing companies.
 */
class CompanyType extends Model
{
    protected $fillable = [
        'key',
        'display_name',
        'description',
        'vocabulary',
        'bundle_version',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'vocabulary' => 'array',
        'bundle_version' => 'integer',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    /**
     * The central connection from tenancy config.
     */
    public function getConnectionName(): string
    {
        return config('tenancy.database.central_connection', 'central');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('display_name');
    }
}
