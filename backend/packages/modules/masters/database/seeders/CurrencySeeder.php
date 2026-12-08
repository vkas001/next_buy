<?php

namespace Ibiz\Modules\Masters\Database\Seeders;

use Ibiz\Modules\Masters\Models\Currency;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

class CurrencySeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('currencies')) {
            return;
        }

        Currency::query()->updateOrCreate(
            ['code' => 'NPR'],
            [
                'name' => 'Nepalese Rupee',
                'symbol' => 'Rs.',
                'subunit_name' => 'Paisa',
                'subunit_symbol' => 'Ps.',
                'decimal_places' => 2,
                'format' => 'symbol_before',
                'locale' => 'ne-NP',
                'is_active' => true,
            ]
        );

        // Optional currencies are prepared for future multi-currency activation.
        Currency::query()->updateOrCreate(
            ['code' => 'USD'],
            [
                'name' => 'US Dollar',
                'symbol' => '$',
                'subunit_name' => 'Cent',
                'subunit_symbol' => 'c',
                'decimal_places' => 2,
                'format' => 'symbol_before',
                'locale' => 'en-US',
                'is_active' => false,
            ]
        );

        Currency::query()->updateOrCreate(
            ['code' => 'INR'],
            [
                'name' => 'Indian Rupee',
                'symbol' => 'Rs.',
                'subunit_name' => 'Paisa',
                'subunit_symbol' => 'Ps.',
                'decimal_places' => 2,
                'format' => 'symbol_before',
                'locale' => 'en-IN',
                'is_active' => false,
            ]
        );
    }
}
