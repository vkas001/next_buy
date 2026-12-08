<?php

declare(strict_types=1);

namespace Ibiz\Modules\Masters\Database\Factories;

use Ibiz\Modules\Masters\Models\TaxCategory;
use Illuminate\Database\Eloquent\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TaxCategory>
 */
#[UseModel(TaxCategory::class)]
class TaxCategoryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->unique()->words(2, true),
            'type' => $this->faker->randomElement(['goods', 'services']),
            'rate_local' => 13,
            'rate_imp_exp' => 13,
            'zero_tax_type' => null,
            'tax_on_mrp' => false,
            'mrp_tax_rate' => null,
            'tax_on_mrp_type' => null,
            'service_tax_rate' => null,
            'is_active' => true,
            'is_default' => false,
        ];
    }
}
