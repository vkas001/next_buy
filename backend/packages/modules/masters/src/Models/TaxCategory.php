<?php

namespace Ibiz\Modules\Masters\Models;

use App\Traits\CompanyScoped;
use Ibiz\Modules\Inventory\Models\Item\ItemGroup;
use Ibiz\Modules\Masters\Database\Factories\TaxCategoryFactory;
use Ibiz\Modules\Tax\Models\TaxRateChange;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[UseFactory(TaxCategoryFactory::class)]
class TaxCategory extends Model
{
    /** @use HasFactory<TaxCategoryFactory> */
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'name',
        'type',
        'rate_local',
        'rate_imp_exp',
        'zero_tax_type',
        'tax_on_mrp',
        'mrp_tax_rate',
        'tax_on_mrp_type',
        'service_tax_rate',
        'is_active',
        'is_default',
    ];

    protected $casts = [
        'rate_local' => 'float',
        'rate_imp_exp' => 'float',
        'tax_on_mrp' => 'boolean',
        'mrp_tax_rate' => 'float',
        'service_tax_rate' => 'float',
        'is_active' => 'boolean',
        'is_default' => 'boolean',
    ];

    /**
     * TaxCategory has many tax rate changes
     */
    public function taxRateChanges(): HasMany
    {
        return $this->hasMany(TaxRateChange::class);
    }

    /**
     * TaxCategory has many item groups
     */
    public function itemGroups(): HasMany
    {
        return $this->hasMany(ItemGroup::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeDefault($query)
    {
        return $query->where('is_default', true);
    }

    public function getTaxModeAttribute($value): ?string
    {
        return $value ?: ($this->attributes['tax_on_mrp_type'] ?? null);
    }

    public function getLocalTaxRateAttribute($value): float
    {
        return (float) ($value ?? $this->attributes['rate_local'] ?? 0);
    }

    public function getImportExportRateAttribute($value): float
    {
        return (float) ($value ?? $this->attributes['rate_imp_exp'] ?? 0);
    }
}
