<?php

namespace Ibiz\Modules\Masters\Models;

use App\Traits\CompanyScoped;
use Ibiz\Modules\Masters\Database\Factories\CurrencyFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[UseFactory(CurrencyFactory::class)]
class Currency extends Model
{
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'code',
        'name',
        'symbol',
        'subunit_name',
        'subunit_symbol',
        'subunit_to_unit',
        'decimal_places',
        'format',
        'locale',
        'is_active',
    ];

    protected $casts = [
        'decimal_places' => 'integer',
        'is_active' => 'boolean',
    ];

    public function baseCompanyCurrencySettings(): HasMany
    {
        return $this->hasMany(CompanyCurrencySetting::class, 'base_currency_id');
    }

    public function displayCompanyCurrencySettings(): HasMany
    {
        return $this->hasMany(CompanyCurrencySetting::class, 'display_currency_id');
    }

    public function companyCurrencySettings(): HasMany
    {
        return $this->hasMany(CompanyCurrencySetting::class, 'base_currency_id');
    }
}
