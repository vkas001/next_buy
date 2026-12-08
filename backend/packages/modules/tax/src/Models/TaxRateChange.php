<?php

namespace Ibiz\Modules\Tax\Models;

use App\Traits\CompanyScoped;
use Database\Factories\Tenant\Tax\TaxRateChangeFactory;
use Ibiz\Modules\Masters\Models\TaxCategory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaxRateChange extends Model
{
    /** @use HasFactory<TaxRateChangeFactory> */
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'tax_category_id',
        'effective_date',
        'effective_from',
        'rate_local',
        'rate_imp_exp',
        'rate_local_surcharge',
        'rate_imp_exp_surcharge',
        'local_surcharge_rate',
        'import_export_surcharge_rate',
        'entry_tax_rate',
        'zero_tax_type',
        'tax_on_mrp',
        'mrp_tax_rate',
        'tax_on_mrp_type',
        'service_tax_rate',
        'is_active',
    ];

    protected $casts = [
        'effective_date' => 'date',
        'effective_from' => 'date',
        'rate_local' => 'float',
        'rate_imp_exp' => 'float',
        'local_surcharge_rate' => 'float',
        'import_export_surcharge_rate' => 'float',
        'entry_tax_rate' => 'float',
        'tax_on_mrp' => 'boolean',
        'mrp_tax_rate' => 'float',
        'service_tax_rate' => 'float',
        'is_active' => 'boolean',
    ];

    /**
     * TaxRateChange belongs to a tax category
     */
    public function taxCategory(): BelongsTo
    {
        return $this->belongsTo(TaxCategory::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function getEffectiveFromAttribute($value): ?string
    {
        if ($value) {
            return $value;
        }

        return $this->effective_date?->toDateString();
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
