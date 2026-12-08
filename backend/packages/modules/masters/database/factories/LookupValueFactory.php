<?php

declare(strict_types=1);

namespace Ibiz\Modules\Masters\Database\Factories;

use Ibiz\Modules\Masters\Models\LookupValue;
use Illuminate\Database\Eloquent\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LookupValue>
 */
#[UseModel(LookupValue::class)]
class LookupValueFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $value = $this->faker->unique()->slug(2);

        return [
            'group_key' => 'demo_group',
            'label' => $this->faker->unique()->words(3, true),
            'label_alias' => null,
            'value' => $value,
            'sort_order' => $this->faker->numberBetween(0, 100),
            'is_active' => true,
        ];
    }
}
