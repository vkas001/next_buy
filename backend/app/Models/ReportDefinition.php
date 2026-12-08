<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A report node in the category-driven report tree. Central catalog, keyed by
 * `company_categories.key` or `*` (universal) — mirrors `module_categories`.
 */
class ReportDefinition extends Model
{
    use HasFactory;

    public const UNIVERSAL = '*';

    public function getConnectionName(): string
    {
        return config('tenancy.database.central_connection', 'central');
    }

    protected $fillable = [
        'category_key',
        'key',
        'label',
        'section',
        'component_name',
        'icon',
        'permission',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    /**
     * Rows usable by a category: the universal set plus the category's own.
     *
     * @param  Builder<ReportDefinition>  $query
     */
    public function scopeForCategory(Builder $query, ?string $categoryKey): Builder
    {
        $keys = $categoryKey === null || $categoryKey === ''
            ? [self::UNIVERSAL]
            : [self::UNIVERSAL, $categoryKey];

        return $query->whereIn('category_key', $keys)->where('is_active', true);
    }
}
