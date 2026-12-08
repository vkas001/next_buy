<?php

namespace Ibiz\Modules\Masters\Database\Seeders;

use Ibiz\Modules\Masters\Models\LookupValue;
use Illuminate\Database\Seeder;

class LookupValueSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $groups = [
            'date_type' => [
                ['label' => 'AD', 'label_alias' => 'Gregorian', 'value' => 'AD'],
                ['label' => 'BS', 'label_alias' => 'Bikram Sambat', 'value' => 'BS'],
            ],
            'balance_type' => [
                ['label' => 'Debit', 'label_alias' => 'Dr', 'value' => 'D'],
                ['label' => 'Credit', 'label_alias' => 'Cr', 'value' => 'C'],
            ],
            'tax_category_type' => [
                ['label' => 'Goods', 'label_alias' => null, 'value' => 'goods'],
                ['label' => 'Services', 'label_alias' => null, 'value' => 'services'],
            ],
            'zero_tax_type' => [
                ['label' => 'Exempt', 'label_alias' => null, 'value' => 'exempt'],
                ['label' => 'Nil Rated', 'label_alias' => null, 'value' => 'nil-rated'],
                ['label' => 'Tax Paid', 'label_alias' => null, 'value' => 'tax-paid'],
            ],
            'tax_on_mrp_type' => [
                ['label' => 'Inclusive', 'label_alias' => null, 'value' => 'inclusive'],
                ['label' => 'Exclusive', 'label_alias' => null, 'value' => 'exclusive'],
            ],
            'voucher_entry_type' => [
                ['label' => 'Debit', 'label_alias' => 'Dr', 'value' => 'D'],
                ['label' => 'Credit', 'label_alias' => 'Cr', 'value' => 'C'],
            ],
            'account_status' => [
                ['label' => 'Active', 'label_alias' => null, 'value' => 'active'],
                ['label' => 'Inactive', 'label_alias' => null, 'value' => 'inactive'],
            ],
            'bank_account_type' => [
                ['label' => 'Savings', 'label_alias' => null, 'value' => 'savings'],
                ['label' => 'Current', 'label_alias' => null, 'value' => 'current'],
                ['label' => 'Checking', 'label_alias' => null, 'value' => 'checking'],
                ['label' => 'Other', 'label_alias' => null, 'value' => 'other'],
            ],
            'local_tax_default_type' => [
                ['label' => 'Exempt', 'label_alias' => null, 'value' => 'exempt'],
                ['label' => 'Zero Rated', 'label_alias' => null, 'value' => 'zero-rated'],
                ['label' => 'Taxable', 'label_alias' => null, 'value' => 'taxable'],
            ],
            'discount_structure_type' => [
                ['label' => 'Absolute', 'label_alias' => null, 'value' => 'absolute'],
                ['label' => 'Percentage', 'label_alias' => null, 'value' => 'percentage'],
                ['label' => 'Per Package Quantity', 'label_alias' => null, 'value' => 'per_package_quantity'],
                ['label' => 'Per Main Quantity', 'label_alias' => null, 'value' => 'per_main_quantity'],
                ['label' => 'Per Alt Quantity', 'label_alias' => null, 'value' => 'per_alt_quantity'],
            ],
            'bill_sundry_type' => [
                ['label' => 'Addition', 'label_alias' => null, 'value' => 'addition'],
                ['label' => 'Deduction', 'label_alias' => null, 'value' => 'deduction'],
            ],
            'bill_sundry_value_type' => [
                ['label' => 'Fixed', 'label_alias' => null, 'value' => 'fixed'],
                ['label' => 'Percentage', 'label_alias' => null, 'value' => 'percentage'],
            ],
            'stock_transaction_type' => [
                ['label' => 'In', 'label_alias' => 'Stock In', 'value' => 'in'],
                ['label' => 'Out', 'label_alias' => 'Stock Out', 'value' => 'out'],
            ],
            'discount_on' => [
                ['label' => 'Item', 'label_alias' => null, 'value' => 'item'],
                ['label' => 'Bill', 'label_alias' => null, 'value' => 'bill'],
                ['label' => 'Net', 'label_alias' => null, 'value' => 'net'],
            ],
            'local_tax_default_type_legacy' => [
                ['label' => 'Goods', 'label_alias' => null, 'value' => 'goods'],
                ['label' => 'Services', 'label_alias' => null, 'value' => 'services'],
            ],
            'discount_structure_type_legacy' => [
                ['label' => 'Fixed', 'label_alias' => null, 'value' => 'fixed'],
                ['label' => 'Percentage', 'label_alias' => null, 'value' => 'percentage'],
            ],
            'module_alias' => [
                ['label' => 'Dashboard', 'label_alias' => null, 'value' => 'dashboard'],
                ['label' => 'Master Data', 'label_alias' => null, 'value' => 'master_data'],
                ['label' => 'Taxation', 'label_alias' => null, 'value' => 'taxation'],
                ['label' => 'Transactions', 'label_alias' => null, 'value' => 'transactions'],
                ['label' => 'Vouchers', 'label_alias' => 'Bill Entry', 'value' => 'vouchers'],
                ['label' => 'Items', 'label_alias' => 'Products', 'value' => 'items'],
                ['label' => 'Accounts', 'label_alias' => 'Ledgers', 'value' => 'accounts'],
            ],
        ];

        foreach ($groups as $groupKey => $items) {
            foreach ($items as $index => $item) {
                LookupValue::updateOrCreate(
                    [
                        'group_key' => $groupKey,
                        'value' => $item['value'],
                    ],
                    [
                        'label' => $item['label'],
                        'label_alias' => $item['label_alias'],
                        'sort_order' => $index + 1,
                        'is_active' => true,
                    ]
                );
            }
        }
    }
}
