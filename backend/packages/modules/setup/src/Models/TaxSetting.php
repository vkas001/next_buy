<?php

namespace Ibiz\Modules\Setup\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TaxSetting extends Model
{
    use CompanyScoped;
    use HasFactory;

    protected $fillable = [
        'enable_vat',
        'tin',
        'additional_tax_caption',
        'default_tax_rate_1',
        'default_tax_rate_2',
        'is_active',
    ];

    protected $casts = [
        'enable_vat' => 'boolean',
        'default_tax_rate_1' => 'decimal:2',
        'default_tax_rate_2' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * The single settings row for the active company database.
     */
    public static function forCurrentCompany(): ?self
    {
        return static::query()->first();
    }
}
