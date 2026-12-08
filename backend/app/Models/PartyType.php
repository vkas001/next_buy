<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A party type is the category-specific role a party plays — student, patient,
 * customer, client, guest, member, supplier. Keyed by company category
 * (`company_categories.key`), or `*` for the universal types every category
 * receives. The catalog lives in the central DB alongside `module_categories`.
 */
class PartyType extends Model
{
    use HasFactory;

    /** Category key holding the universal types shared by every category. */
    public const UNIVERSAL = '*';

    public function getConnectionName(): string
    {
        return config('tenancy.database.central_connection', 'central');
    }

    protected $fillable = [
        'category_key',
        'key',
        'label',
        'plural',
        'is_system',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'is_system' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    /**
     * @return HasMany<PartyTypeField, $this>
     */
    public function fields(): HasMany
    {
        return $this->hasMany(PartyTypeField::class)->orderBy('sort_order');
    }

    /**
     * Types usable by a category: the universal set plus the category's own,
     * active only, ordered for display.
     *
     * @param  Builder<PartyType>  $query
     */
    public function scopeForCategory(Builder $query, ?string $categoryKey): Builder
    {
        $keys = $categoryKey === null || $categoryKey === ''
            ? [self::UNIVERSAL]
            : [self::UNIVERSAL, $categoryKey];

        return $query->whereIn('category_key', $keys)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('label');
    }
}
