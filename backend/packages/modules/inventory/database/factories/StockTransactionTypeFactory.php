<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Database\Factories;

use Ibiz\Modules\Inventory\Models\Stock\StockTransactionType;
use Illuminate\Database\Eloquent\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockTransactionType>
 */
#[UseModel(StockTransactionType::class)]
class StockTransactionTypeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $movement = $this->faker->randomElement(['in', 'out']);

        return [
            'code' => strtoupper($this->faker->unique()->lexify('TX-??????')),
            'name' => $this->faker->unique()->words(2, true),
            'movement_type' => $movement,
            'affects_valuation' => true,
            'affects_accounting' => $movement === 'in',
            'description' => null,
        ];
    }
}
