<?php

namespace Ibiz\Modules\Setup\Database\Seeders;

use Database\Seeders\Tenant\Concerns\SeederSupport;
use Database\Seeders\Tenant\SeedReport;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TaxSettingSeeder extends Seeder
{
    use SeederSupport;

    public function run(): void
    {
        if (! $this->hasTable('tax_settings')) {
            return;
        }

        foreach ($this->companyIds() as $companyId) {
            $scope = [];
            if ($this->hasColumn('tax_settings', 'company_id') && $companyId !== null) {
                $scope['company_id'] = $companyId;
            }

            $payload = $this->filterColumns('tax_settings', array_merge($scope, [
                'enable_vat' => false,
                'tin' => null,
                'additional_tax_caption' => 'Additional Tax',
                'default_tax_rate_1' => 13,
                'default_tax_rate_2' => 0,
            ], $this->timestampsIfPresent('tax_settings')));

            if ($payload === []) {
                continue;
            }

            DB::table('tax_settings')->updateOrInsert($scope, $payload);
            SeedReport::addSeededTable('tax_settings');
        }
    }
}
