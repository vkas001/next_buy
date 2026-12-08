<?php

namespace Ibiz\Modules\Billing\Database\Seeders;

use Database\Seeders\Tenant\Concerns\SeederSupport;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DiscountStructureSeeder extends Seeder
{
    use SeederSupport;

    public function run(): void
    {
        if (! $this->hasTable('discount_structures')) {
            return;
        }

        $typeOptions = $this->enumValues('discount_structures', 'type');
        $discountOnOptions = $this->enumValues('discount_structures', 'discount_on');
        $applicationTypeOptions = $this->enumValues('discount_structures', 'application_type');
        $discountAsOptions = $this->enumValues('discount_structures', 'discount_as');

        foreach ($this->companyIds() as $companyId) {
            $branchId = $this->hasColumn('discount_structures', 'branch_id') ? $this->defaultBranchId($companyId) : null;

            foreach ($this->rows() as $row) {
                $type = $row['type'];
                if ($typeOptions !== [] && ! in_array($type, $typeOptions, true)) {
                    $type = $row['discount_as'] === 'percentage' ? 'percentage' : 'fixed';
                }

                $discountOn = $row['discount_on'];
                if ($discountOnOptions !== [] && ! in_array($discountOn, $discountOnOptions, true)) {
                    $discountOn = in_array('item', $discountOnOptions, true) ? 'item'
                        : (in_array('bill', $discountOnOptions, true) ? 'bill' : $discountOnOptions[0]);
                }

                $applicationType = $row['application_type'];
                if ($applicationTypeOptions !== [] && ! in_array($applicationType, $applicationTypeOptions, true)) {
                    $applicationType = $applicationTypeOptions[0];
                }

                $discountAs = $row['discount_as'];
                if ($discountAsOptions !== [] && ! in_array($discountAs, $discountAsOptions, true)) {
                    $discountAs = in_array('percentage', $discountAsOptions, true) ? 'percentage'
                        : (in_array('fixed', $discountAsOptions, true) ? 'fixed' : $discountAsOptions[0]);
                }

                $this->upsertByName('discount_structures', $companyId, $row['name'], [
                    'type' => $type,
                    'discount_as' => $discountAs,
                    'discount_on' => $discountOn,
                    'application_type' => $applicationType,
                    'value' => 0,
                    'caption' => $row['name'],
                    'alias' => Str::upper(Str::substr(Str::slug($row['name'], '_'), 0, 30)),
                    'description' => 'Nepal default discount structure',
                    'is_active' => true,
                    'is_system' => true,
                ], $branchId);
            }
        }
    }

    /**
     * @return array<int, array{name: string, type: string, discount_as: string, discount_on: string, application_type: string}>
     */
    protected function rows(): array
    {
        return [
            ['name' => 'Simple Discount, % of Price', 'type' => 'simple', 'discount_as' => 'percentage', 'discount_on' => 'price', 'application_type' => 'per_item_quantity'],
            ['name' => 'Simple Discount, % of MRP', 'type' => 'simple', 'discount_as' => 'percentage', 'discount_on' => 'mrp', 'application_type' => 'per_item_quantity'],
            ['name' => 'Simple Discount, % of Amount', 'type' => 'simple', 'discount_as' => 'percentage', 'discount_on' => 'amount', 'application_type' => 'per_item_quantity'],
            ['name' => 'Simple Discount, /Main Unit', 'type' => 'simple', 'discount_as' => 'per_unit', 'discount_on' => 'main_unit', 'application_type' => 'per_item_quantity'],
            ['name' => 'Simple Discount, /Alt. Unit', 'type' => 'simple', 'discount_as' => 'per_unit', 'discount_on' => 'alternate_unit', 'application_type' => 'per_item_quantity'],
            ['name' => 'Simple Discount, Absolute Amount', 'type' => 'simple', 'discount_as' => 'absolute_amount', 'discount_on' => 'amount', 'application_type' => 'per_all_quantity'],
            ['name' => 'Compound Discount, % of Price', 'type' => 'compound', 'discount_as' => 'percentage', 'discount_on' => 'price', 'application_type' => 'per_item_quantity'],
            ['name' => 'Compound Discount, % of MRP', 'type' => 'compound', 'discount_as' => 'percentage', 'discount_on' => 'mrp', 'application_type' => 'per_item_quantity'],
            ['name' => 'Compound Discount, % of Amount', 'type' => 'compound', 'discount_as' => 'percentage', 'discount_on' => 'amount', 'application_type' => 'per_item_quantity'],
            ['name' => 'Compound Discount, % of List Price', 'type' => 'compound', 'discount_as' => 'percentage', 'discount_on' => 'list_price', 'application_type' => 'per_item_quantity'],
            ['name' => 'Compound Discount, /Main Unit', 'type' => 'compound', 'discount_as' => 'per_unit', 'discount_on' => 'main_unit', 'application_type' => 'per_item_quantity'],
            ['name' => 'Compound Discount, /Alt. Unit', 'type' => 'compound', 'discount_as' => 'per_unit', 'discount_on' => 'alternate_unit', 'application_type' => 'per_item_quantity'],
            ['name' => 'Compound Discount, Absolute Amount', 'type' => 'compound', 'discount_as' => 'absolute_amount', 'discount_on' => 'amount', 'application_type' => 'per_all_quantity'],
            ['name' => 'Simple Discount, /Pkg. Unit', 'type' => 'simple', 'discount_as' => 'per_unit', 'discount_on' => 'package_unit', 'application_type' => 'per_package_quantity'],
            ['name' => 'Compound Discount, /Pkg. Unit', 'type' => 'compound', 'discount_as' => 'per_unit', 'discount_on' => 'package_unit', 'application_type' => 'per_package_quantity'],
        ];
    }
}
