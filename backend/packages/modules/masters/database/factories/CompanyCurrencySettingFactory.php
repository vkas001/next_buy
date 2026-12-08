<?php

declare(strict_types=1);

namespace Ibiz\Modules\Masters\Database\Factories;

use Ibiz\Modules\Masters\Models\CompanyCurrencySetting;
use Ibiz\Modules\Masters\Models\Currency;
use Illuminate\Database\Eloquent\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompanyCurrencySetting>
 */
#[UseModel(CompanyCurrencySetting::class)]
class CompanyCurrencySettingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $currency = Currency::factory();

        return [
            'base_currency_id' => $currency,
            'display_currency_id' => $currency,
            'allow_multi_currency' => false,
            'currency_format_type' => 'south_asian',
            'decimal_places' => 2,
            'calculation_factor' => 100,
            'calculation_scale' => 2,
            'display_scale' => 2,
            'posting_scale' => 2,
            'thousand_separator' => ',',
            'decimal_separator' => '.',
            'show_symbol' => true,
            'symbol_position' => 'before',
            'show_symbol_space' => false,
            'show_code' => false,
            'rounding_method' => 'half_up',
            'rounding_precision' => 2,
            'amount_in_words_language' => 'en',
            'is_active' => true,
        ];
    }
}
