<?php

declare(strict_types=1);

namespace Ibiz\Modules\Masters\Database\Factories;

use Ibiz\Modules\Masters\Models\CashDenomination;
use Ibiz\Modules\Masters\Models\Currency;
use Illuminate\Database\Eloquent\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CashDenomination>
 */
#[UseModel(CashDenomination::class)]
class CashDenominationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $value = $this->faker->randomElement([1, 2, 5, 10, 20, 25, 50, 100, 500, 1000]);

        return [
            'name' => "Denom {$value}",
            'code' => strtoupper($this->faker->unique()->lexify('D-????')),
            'value' => $value,
            'type' => $this->faker->randomElement(['note', 'coin']),
            'currency_id' => Currency::factory(),
            'color' => $this->faker->safeColorName(),
            'image_path' => null,
            'is_active' => true,
            'sort_order' => $this->faker->numberBetween(0, 100),
        ];
    }
}
