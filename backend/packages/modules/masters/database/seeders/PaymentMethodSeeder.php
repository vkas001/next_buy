<?php

namespace Ibiz\Modules\Masters\Database\Seeders;

use Ibiz\Modules\Masters\Models\PaymentMethod;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

/**
 * Seeds default payment methods into the ACTIVE company database. Rows are
 * keyed by `code` alone — company DBs are isolated per company and
 * `payment_methods` has no company_id column.
 */
class PaymentMethodSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('payment_methods')) {
            return;
        }

        foreach (PaymentMethod::SEEDED_METHODS as $method) {
            PaymentMethod::query()->updateOrCreate(
                ['code' => $method['code']],
                [
                    'name' => $method['name'],
                    'category' => $method['category'],
                    'is_system' => true,
                    'is_active' => true,
                ]
            );
        }
    }
}
