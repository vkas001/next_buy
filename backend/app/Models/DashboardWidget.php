<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A dashboard widget for a company category (central catalog, `*` = universal).
 */
class DashboardWidget extends Model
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
        'variant',
        'size',
        'workspaces',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'workspaces' => 'array',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    /**
     * @param  Builder<DashboardWidget>  $query
     */
    public function scopeForCategory(Builder $query, ?string $categoryKey): Builder
    {
        $keys = $categoryKey === null || $categoryKey === ''
            ? [self::UNIVERSAL]
            : [self::UNIVERSAL, $categoryKey];

        return $query->whereIn('category_key', $keys)->where('is_active', true);
    }
}
