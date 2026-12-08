<?php

namespace Ibiz\Modules\Inventory\Database\Seeders;

use Database\Seeders\Tenant\Concerns\SeederSupport;
use Database\Seeders\Tenant\SeedReport;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class UnitSeeder extends Seeder
{
    use SeederSupport;

    public function run(): void
    {
        if ($this->hasTable('units')) {
            $this->seedUnitsTable();
            $this->seedUnitConversions();

            return;
        }

        if ($this->hasTable('lookup_values')) {
            $this->seedLookupUnits();

            return;
        }

        SeedReport::addMissingTable('units');
    }

    protected function seedUnitsTable(): void
    {
        foreach ($this->unitNames() as $name) {
            $scope = ['name' => $name];
            $payload = $this->filterColumns('units', array_merge($scope, [
                'short_name' => $name,
                'is_active' => true,
            ], $this->timestampsIfPresent('units')));

            DB::table('units')->updateOrInsert($scope, $payload);
            SeedReport::addSeededTable('units');
        }
    }

    protected function seedLookupUnits(): void
    {
        $sort = 0;
        foreach ($this->unitNames() as $name) {
            $sort++;
            $scope = ['group_key' => 'unit', 'value' => strtolower(str_replace(['.', ' '], ['', '_'], $name))];
            $payload = $this->filterColumns('lookup_values', array_merge($scope, [
                'label' => $name,
                'label_alias' => $name,
                'sort_order' => $sort,
                'is_active' => true,
            ], $this->timestampsIfPresent('lookup_values')));

            DB::table('lookup_values')->updateOrInsert($scope, $payload);
            SeedReport::addSeededTable('lookup_values');
        }
    }

    protected function seedUnitConversions(): void
    {
        if (! $this->hasTable('unit_conversions')) {
            return;
        }

        $conversions = [
            ['from' => 'Dozen', 'to' => 'Pcs.', 'factor' => 12],
            ['from' => 'Kgs.', 'to' => 'Gms.', 'factor' => 1000],
            ['from' => 'Tonne', 'to' => 'Kgs.', 'factor' => 1000],
            ['from' => 'Litre', 'to' => 'ML', 'factor' => 1000],
        ];

        foreach ($conversions as $row) {
            $fromId = DB::table('units')->where('name', $row['from'])->value('id');
            $toId = DB::table('units')->where('name', $row['to'])->value('id');
            if ($fromId === null || $toId === null) {
                continue;
            }

            $scope = ['from_unit_id' => $fromId, 'to_unit_id' => $toId];
            $payload = $this->filterColumns('unit_conversions', array_merge($scope, [
                'conversion_factor' => $row['factor'],
                'factor' => $row['factor'],
                'is_active' => true,
            ], $this->timestampsIfPresent('unit_conversions')));

            DB::table('unit_conversions')->updateOrInsert($scope, $payload);
            SeedReport::addSeededTable('unit_conversions');
        }
    }

    /**
     * @return string[]
     */
    protected function unitNames(): array
    {
        return [
            'Units',
            'N.A.',
            'Pcs.',
            'Kgs.',
            'Gms.',
            'Metre',
            'Dozen',
            'Tonne',
            'Litre',
            'ML',
            'Box',
            'Packet',
            'Carton',
            'Bag',
            'Roll',
            'Set',
            'Pair',
            'Bundle',
        ];
    }
}
