<?php

namespace Ibiz\Modules\Masters\Database\Seeders;

use Database\Seeders\Tenant\Concerns\SeederSupport;
use Database\Seeders\Tenant\SeedReport;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CurrencySettingSeeder extends Seeder
{
    use SeederSupport;

    public function run(): void
    {
        if (! $this->hasTable('currency_settings')) {
            return;
        }

        foreach ($this->companyIds() as $companyId) {
            $scope = [];
            if ($this->hasColumn('currency_settings', 'company_id') && $companyId !== null) {
                $scope['company_id'] = $companyId;
            }

            $payload = $this->filterColumns('currency_settings', array_merge($scope, [
                'currency_name' => 'NPR',
                'symbol' => 'Rs.',
                'string' => 'Rupees',
                'sub_string' => 'Paisa',
                'format' => 'Rs. 0,0.00',
                'character' => 'रु',
            ], $this->timestampsIfPresent('currency_settings')));

            if ($payload === []) {
                continue;
            }

            DB::table('currency_settings')->updateOrInsert($scope, $payload);
            SeedReport::addSeededTable('currency_settings');
        }
    }
}
