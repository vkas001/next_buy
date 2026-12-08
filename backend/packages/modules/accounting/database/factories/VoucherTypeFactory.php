<?php

declare(strict_types=1);

namespace Ibiz\Modules\Accounting\Database\Factories;

use Ibiz\Modules\Accounting\Models\Voucher\VoucherType;
use Illuminate\Database\Eloquent\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VoucherType>
 */
#[UseModel(VoucherType::class)]
class VoucherTypeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->unique()->words(2, true),
            'code' => strtoupper($this->faker->unique()->lexify('VT-???')),
            'affects_inventory' => false,
            'affects_accounting' => true,
            'is_active' => true,
            'document_template_id' => null,
        ];
    }
}
