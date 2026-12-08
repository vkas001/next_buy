<?php

declare(strict_types=1);

namespace Ibiz\Modules\Masters\Database\Factories;

use Ibiz\Modules\Masters\Models\PaymentMethod;
use Illuminate\Database\Eloquent\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PaymentMethod>
 */
#[UseModel(PaymentMethod::class)]
class PaymentMethodFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_account_id' => null,
            'name' => $this->faker->unique()->words(2, true),
            'code' => strtoupper($this->faker->unique()->lexify('PM-????')),
            'category' => $this->faker->randomElement(['cash', 'card', 'bank', 'online', 'credit', 'other']),
            'is_system' => false,
            'is_active' => true,
        ];
    }
}
