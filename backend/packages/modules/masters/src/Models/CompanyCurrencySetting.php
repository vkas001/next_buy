<?php

namespace Ibiz\Modules\Masters\Models;

use App\Models\Company;
use App\Traits\CompanyScoped;
use Ibiz\Modules\Masters\Database\Factories\CompanyCurrencySettingFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[UseFactory(CompanyCurrencySettingFactory::class)]
class CompanyCurrencySetting extends Model
{
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'base_currency_id',
        'display_currency_id',
        'allow_multi_currency',
        'currency_format_type',
        'decimal_places',
        'calculation_factor',
        'calculation_scale',
        'display_scale',
        'posting_scale',
        'thousand_separator',
        'decimal_separator',
        'show_symbol',
        'symbol_position',
        'show_symbol_space',
        'show_code',
        'rounding_method',
        'rounding_precision',
        'amount_in_words_language',
        'is_active',
    ];

    protected $casts = [
        'allow_multi_currency' => 'boolean',
        'decimal_places' => 'integer',
        'calculation_factor' => 'integer',
        'calculation_scale' => 'integer',
        'display_scale' => 'integer',
        'posting_scale' => 'integer',
        'rounding_precision' => 'integer',
        'show_symbol' => 'boolean',
        'show_symbol_space' => 'boolean',
        'show_code' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function baseCurrency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'base_currency_id');
    }

    public function displayCurrency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'display_currency_id');
    }
}
