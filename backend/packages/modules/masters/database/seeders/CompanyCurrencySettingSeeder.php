<?php

namespace Ibiz\Modules\Masters\Database\Seeders;

use Ibiz\Modules\Masters\Models\CompanyCurrencySetting;
use Ibiz\Modules\Masters\Models\Currency;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

class CompanyCurrencySettingSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('company_currency_settings')) {
            return;
        }

        $npr = Currency::query()->where('code', 'NPR')->first();
        if (! $npr) {
            return;
        }

        // Company DBs are isolated per company; the seeders run once per
        // company (CompanyDatabaseManager activates that company's DB), so
        // this upserts the single settings row for the active connection.
        CompanyCurrencySetting::withoutTenantScopeForce(function () use ($npr): void {
            $attributes = [
                'base_currency_id' => $npr->id,
                'display_currency_id' => $npr->id,
                'allow_multi_currency' => false,
                'currency_format_type' => 'south_asian',
                'decimal_places' => 2,
                // Explicit money precision; factor 100 keeps legacy data meaning.
                'calculation_factor' => 100,
                'calculation_scale' => 2,
                'display_scale' => 2,
                'posting_scale' => 2,
                'rounding_method' => 'half_up',
                'rounding_precision' => 2,
                'show_symbol' => true,
                'show_code' => false,
                'amount_in_words_language' => 'en',
                'is_active' => true,
            ];

            $setting = CompanyCurrencySetting::withoutGlobalScope('tenant_filter')->first();
            if ($setting) {
                $setting->update($attributes);
            } else {
                CompanyCurrencySetting::withoutGlobalScope('tenant_filter')->create($attributes);
            }
        });
    }
}
