<?php

declare(strict_types=1);

namespace Ibiz\Modules\Masters\Database\Factories;

use Ibiz\Modules\Masters\Models\Currency;
use Illuminate\Database\Eloquent\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Currency>
 */
#[UseModel(Currency::class)]
class CurrencyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper($this->faker->unique()->lexify('???')),
            'name' => $this->faker->unique()->currencyName(),
            'symbol' => $this->faker->randomElement(['Rs.', '$', '€', '£', '₨']),
            'subunit_name' => 'paisa',
            'subunit_symbol' => 'ps',
            'subunit_to_unit' => 100,
            'decimal_places' => 2,
            'format' => '%s%v',
            'locale' => 'en',
            'is_active' => true,
        ];
    }
}
