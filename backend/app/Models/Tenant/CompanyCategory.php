<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Industry category for a company (e.g. hospital, school, factory).
 *
 * Lives in the tenant DB, referenced by companies.category.
 * Carries a vocabulary JSON blob for industry-specific label overrides.
 */
class CompanyCategory extends Model
{
    use HasFactory;

    protected $fillable = [
        'key',
        'display_name',
        'description',
        'vocabulary',
        'is_active',
    ];

    protected $casts = [
        'vocabulary' => 'array',
        'is_active' => 'boolean',
    ];
}
