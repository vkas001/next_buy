<?php

namespace Ibiz\Modules\Accounting\Database\Seeders;

use Database\Seeders\Tenant\Concerns\SeederSupport;
use Database\Seeders\Tenant\SeedReport;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AccountGroupSeeder extends Seeder
{
    use SeederSupport;

    public function run(): void
    {
        if (! $this->hasTable('account_groups')) {
            return;
        }

        $position = 0;
        foreach ($this->tree() as $node) {
            $position++;
            $this->upsertNode(null, null, $node, $position);
        }
    }

    /**
     * @param  array<string, mixed>  $node
     */
    protected function upsertNode(?int $parentId, ?int $branchId, array $node, int $displayOrder): ?int
    {
        $table = 'account_groups';
        $name = (string) $node['name'];
        $reportType = (string) ($node['report_type'] ?? 'asset');
        $normalBalance = (string) ($node['normal_balance_type'] ?? 'D');
        $groupNature = $reportType;

        $scope = ['name' => $name];

        $payload = [
            'alias' => $name,
            'print_name' => $name,
            'code' => Str::upper(Str::substr(Str::slug($name, '_'), 0, 40)),
            'type' => $reportType,
            'report_type' => $reportType,
            'group_nature' => $groupNature,
            'normal_balance_type' => $normalBalance,
            'is_primary' => $parentId === null,
            'is_default' => in_array($name, ['Assets', 'Liabilities', 'Equity / Capital', 'Income', 'Expenses'], true),
            'is_system' => true,
            'is_active' => true,
            'display_order' => $displayOrder,
            'description' => 'Nepal default account group',
            'account_group_id' => $parentId,
            'parent_id' => $parentId,
        ];

        $finalPayload = $this->filterColumns($table, array_merge($scope, $payload, $this->timestampsIfPresent($table)));
        DB::table($table)->updateOrInsert($scope, $finalPayload);
        SeedReport::addSeededTable($table);

        $id = $this->idByName($table, null, $name, null);
        if ($id === null) {
            return null;
        }

        // Materialise the tree columns. DB::table() bypasses the AccountGroup
        // model events, so path/depth must be written explicitly or the
        // hierarchy queries (orderBy path, subtree/ancestor lookups) break.
        if ($this->hasColumn($table, 'path') && $this->hasColumn($table, 'depth')) {
            $parentPath = $parentId !== null
                ? (string) DB::table($table)->where('id', $parentId)->value('path')
                : '';

            $path = $parentPath !== '' ? $parentPath.$id.'/' : '/'.$id.'/';
            $depth = $parentId !== null
                ? (int) DB::table($table)->where('id', $parentId)->value('depth') + 1
                : 0;

            DB::table($table)->where('id', $id)->update(['path' => $path, 'depth' => $depth]);
        }

        $children = $node['children'] ?? [];
        $childPosition = 0;
        foreach ($children as $child) {
            $childPosition++;
            $this->upsertNode($id, null, $child, $childPosition);
        }

        return $id;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function tree(): array
    {
        return [
            [
                'name' => 'Assets',
                'report_type' => 'asset',
                'normal_balance_type' => 'D',
                'group_nature' => 'current_asset',
                'children' => [
                    [
                        'name' => 'Current Assets',
                        'report_type' => 'asset',
                        'normal_balance_type' => 'D',
                        'group_nature' => 'current_asset',
                        'children' => [
                            ['name' => 'Cash-in-Hand', 'report_type' => 'asset', 'normal_balance_type' => 'D', 'group_nature' => 'cash'],
                            ['name' => 'Bank Accounts', 'report_type' => 'asset', 'normal_balance_type' => 'D', 'group_nature' => 'bank'],
                            ['name' => 'Accounts Receivable / Sundry Debtors', 'report_type' => 'asset', 'normal_balance_type' => 'D', 'group_nature' => 'debtor'],
                            ['name' => 'Customer Ledger', 'report_type' => 'asset', 'normal_balance_type' => 'D', 'group_nature' => 'debtor'],
                            ['name' => 'Input VAT / VAT Receivable', 'report_type' => 'asset', 'normal_balance_type' => 'D', 'group_nature' => 'vat'],
                            ['name' => 'VAT Refund Receivable', 'report_type' => 'asset', 'normal_balance_type' => 'D', 'group_nature' => 'vat'],
                            ['name' => 'TDS Receivable', 'report_type' => 'asset', 'normal_balance_type' => 'D', 'group_nature' => 'tds'],
                            ['name' => 'Advance to Suppliers', 'report_type' => 'asset', 'normal_balance_type' => 'D', 'group_nature' => 'current_asset'],
                            ['name' => 'Employee Advances', 'report_type' => 'asset', 'normal_balance_type' => 'D', 'group_nature' => 'current_asset'],
                            ['name' => 'Loans and Advances', 'report_type' => 'asset', 'normal_balance_type' => 'D', 'group_nature' => 'current_asset'],
                            ['name' => 'Deposits', 'report_type' => 'asset', 'normal_balance_type' => 'D', 'group_nature' => 'current_asset'],
                            ['name' => 'Prepaid Expenses', 'report_type' => 'asset', 'normal_balance_type' => 'D', 'group_nature' => 'current_asset'],
                            ['name' => 'Closing Stock', 'report_type' => 'asset', 'normal_balance_type' => 'D', 'group_nature' => 'stock'],
                            ['name' => 'Other Current Assets', 'report_type' => 'asset', 'normal_balance_type' => 'D', 'group_nature' => 'current_asset'],
                        ],
                    ],
                    [
                        'name' => 'Fixed Assets',
                        'report_type' => 'asset',
                        'normal_balance_type' => 'D',
                        'group_nature' => 'fixed_asset',
                        'children' => [
                            ['name' => 'Land', 'report_type' => 'asset', 'normal_balance_type' => 'D', 'group_nature' => 'fixed_asset'],
                            ['name' => 'Building', 'report_type' => 'asset', 'normal_balance_type' => 'D', 'group_nature' => 'fixed_asset'],
                            ['name' => 'Furniture and Fixtures', 'report_type' => 'asset', 'normal_balance_type' => 'D', 'group_nature' => 'fixed_asset'],
                            ['name' => 'Computer and Equipment', 'report_type' => 'asset', 'normal_balance_type' => 'D', 'group_nature' => 'fixed_asset'],
                            ['name' => 'Vehicles', 'report_type' => 'asset', 'normal_balance_type' => 'D', 'group_nature' => 'fixed_asset'],
                            ['name' => 'Plant and Machinery', 'report_type' => 'asset', 'normal_balance_type' => 'D', 'group_nature' => 'fixed_asset'],
                            ['name' => 'Office Equipment', 'report_type' => 'asset', 'normal_balance_type' => 'D', 'group_nature' => 'fixed_asset'],
                            ['name' => 'Accumulated Depreciation', 'report_type' => 'asset', 'normal_balance_type' => 'C', 'group_nature' => 'fixed_asset'],
                        ],
                    ],
                    ['name' => 'Investments', 'report_type' => 'asset', 'normal_balance_type' => 'D', 'group_nature' => 'fixed_asset'],
                    ['name' => 'Non Current Assets', 'report_type' => 'asset', 'normal_balance_type' => 'D', 'group_nature' => 'fixed_asset'],
                ],
            ],
            [
                'name' => 'Liabilities',
                'report_type' => 'liability',
                'normal_balance_type' => 'C',
                'group_nature' => 'current_liability',
                'children' => [
                    [
                        'name' => 'Current Liabilities',
                        'report_type' => 'liability',
                        'normal_balance_type' => 'C',
                        'group_nature' => 'current_liability',
                        'children' => [
                            ['name' => 'Accounts Payable / Sundry Creditors', 'report_type' => 'liability', 'normal_balance_type' => 'C', 'group_nature' => 'creditor'],
                            ['name' => 'Supplier Ledger', 'report_type' => 'liability', 'normal_balance_type' => 'C', 'group_nature' => 'creditor'],
                            ['name' => 'Output VAT / VAT Payable', 'report_type' => 'liability', 'normal_balance_type' => 'C', 'group_nature' => 'vat'],
                            ['name' => 'VAT Payable to IRD', 'report_type' => 'liability', 'normal_balance_type' => 'C', 'group_nature' => 'vat'],
                            ['name' => 'TDS Payable', 'report_type' => 'liability', 'normal_balance_type' => 'C', 'group_nature' => 'tds'],
                            ['name' => 'Salary TDS Payable', 'report_type' => 'liability', 'normal_balance_type' => 'C', 'group_nature' => 'tds'],
                            ['name' => 'Rent TDS Payable', 'report_type' => 'liability', 'normal_balance_type' => 'C', 'group_nature' => 'tds'],
                            ['name' => 'Service TDS Payable', 'report_type' => 'liability', 'normal_balance_type' => 'C', 'group_nature' => 'tds'],
                            ['name' => 'Excise Duty Payable', 'report_type' => 'liability', 'normal_balance_type' => 'C', 'group_nature' => 'excise'],
                            ['name' => 'Customs Duty Payable', 'report_type' => 'liability', 'normal_balance_type' => 'C', 'group_nature' => 'customs'],
                            ['name' => 'Salary Payable', 'report_type' => 'liability', 'normal_balance_type' => 'C', 'group_nature' => 'current_liability'],
                            ['name' => 'Wages Payable', 'report_type' => 'liability', 'normal_balance_type' => 'C', 'group_nature' => 'current_liability'],
                            ['name' => 'Rent Payable', 'report_type' => 'liability', 'normal_balance_type' => 'C', 'group_nature' => 'current_liability'],
                            ['name' => 'Audit Fee Payable', 'report_type' => 'liability', 'normal_balance_type' => 'C', 'group_nature' => 'current_liability'],
                            ['name' => 'Electricity Payable', 'report_type' => 'liability', 'normal_balance_type' => 'C', 'group_nature' => 'current_liability'],
                            ['name' => 'Telephone Payable', 'report_type' => 'liability', 'normal_balance_type' => 'C', 'group_nature' => 'current_liability'],
                            ['name' => 'Commission Payable', 'report_type' => 'liability', 'normal_balance_type' => 'C', 'group_nature' => 'current_liability'],
                            ['name' => 'Service Charge Payable', 'report_type' => 'liability', 'normal_balance_type' => 'C', 'group_nature' => 'current_liability'],
                            ['name' => 'Advance from Customers', 'report_type' => 'liability', 'normal_balance_type' => 'C', 'group_nature' => 'current_liability'],
                            ['name' => 'Duties and Taxes Payable', 'report_type' => 'liability', 'normal_balance_type' => 'C', 'group_nature' => 'current_liability'],
                            ['name' => 'Other Current Liabilities', 'report_type' => 'liability', 'normal_balance_type' => 'C', 'group_nature' => 'current_liability'],
                        ],
                    ],
                    [
                        'name' => 'Loans / Borrowings',
                        'report_type' => 'liability',
                        'normal_balance_type' => 'C',
                        'group_nature' => 'loan',
                        'children' => [
                            ['name' => 'Bank Loan', 'report_type' => 'liability', 'normal_balance_type' => 'C', 'group_nature' => 'loan'],
                            ['name' => 'Term Loan', 'report_type' => 'liability', 'normal_balance_type' => 'C', 'group_nature' => 'loan'],
                            ['name' => 'Vehicle Loan', 'report_type' => 'liability', 'normal_balance_type' => 'C', 'group_nature' => 'loan'],
                            ['name' => 'Partner Loan', 'report_type' => 'liability', 'normal_balance_type' => 'C', 'group_nature' => 'loan'],
                            ['name' => 'Other Loans', 'report_type' => 'liability', 'normal_balance_type' => 'C', 'group_nature' => 'loan'],
                        ],
                    ],
                    ['name' => 'Non Current Liabilities', 'report_type' => 'liability', 'normal_balance_type' => 'C', 'group_nature' => 'loan'],
                ],
            ],
            [
                'name' => 'Equity / Capital',
                'report_type' => 'equity',
                'normal_balance_type' => 'C',
                'group_nature' => 'capital',
                'children' => [
                    ['name' => 'Owner Capital', 'report_type' => 'equity', 'normal_balance_type' => 'C', 'group_nature' => 'capital'],
                    ['name' => 'Partner Capital', 'report_type' => 'equity', 'normal_balance_type' => 'C', 'group_nature' => 'capital'],
                    ['name' => 'Share Capital', 'report_type' => 'equity', 'normal_balance_type' => 'C', 'group_nature' => 'capital'],
                    ['name' => 'Retained Earnings', 'report_type' => 'equity', 'normal_balance_type' => 'C', 'group_nature' => 'capital'],
                    ['name' => 'Drawings', 'report_type' => 'equity', 'normal_balance_type' => 'D', 'group_nature' => 'capital'],
                    ['name' => 'Profit and Loss Account', 'report_type' => 'equity', 'normal_balance_type' => 'C', 'group_nature' => 'capital'],
                    ['name' => 'Opening Balance Adjustment', 'report_type' => 'equity', 'normal_balance_type' => 'C', 'group_nature' => 'capital'],
                    ['name' => 'Reserve and Surplus', 'report_type' => 'equity', 'normal_balance_type' => 'C', 'group_nature' => 'capital'],
                ],
            ],
            [
                'name' => 'Income',
                'report_type' => 'income',
                'normal_balance_type' => 'C',
                'group_nature' => 'sales',
                'children' => [
                    [
                        'name' => 'Sales',
                        'report_type' => 'income',
                        'normal_balance_type' => 'C',
                        'group_nature' => 'sales',
                        'children' => [
                            ['name' => 'Local Taxable Sales', 'report_type' => 'income', 'normal_balance_type' => 'C', 'group_nature' => 'sales'],
                            ['name' => 'Local Non-VAT Sales', 'report_type' => 'income', 'normal_balance_type' => 'C', 'group_nature' => 'sales'],
                            ['name' => 'Exempt Sales', 'report_type' => 'income', 'normal_balance_type' => 'C', 'group_nature' => 'sales'],
                            ['name' => 'Zero Rated Sales', 'report_type' => 'income', 'normal_balance_type' => 'C', 'group_nature' => 'sales'],
                            ['name' => 'Export Sales', 'report_type' => 'income', 'normal_balance_type' => 'C', 'group_nature' => 'sales'],
                            ['name' => 'Service Sales', 'report_type' => 'income', 'normal_balance_type' => 'C', 'group_nature' => 'sales'],
                            ['name' => 'Sales Return', 'report_type' => 'income', 'normal_balance_type' => 'D', 'group_nature' => 'sales'],
                        ],
                    ],
                    [
                        'name' => 'Direct Income',
                        'report_type' => 'income',
                        'normal_balance_type' => 'C',
                        'group_nature' => 'direct_income',
                        'children' => [
                            ['name' => 'Freight Income', 'report_type' => 'income', 'normal_balance_type' => 'C', 'group_nature' => 'direct_income'],
                            ['name' => 'Commission Income', 'report_type' => 'income', 'normal_balance_type' => 'C', 'group_nature' => 'direct_income'],
                            ['name' => 'Service Charge Income', 'report_type' => 'income', 'normal_balance_type' => 'C', 'group_nature' => 'direct_income'],
                            ['name' => 'Other Direct Income', 'report_type' => 'income', 'normal_balance_type' => 'C', 'group_nature' => 'direct_income'],
                        ],
                    ],
                    [
                        'name' => 'Indirect Income',
                        'report_type' => 'income',
                        'normal_balance_type' => 'C',
                        'group_nature' => 'indirect_income',
                        'children' => [
                            ['name' => 'Interest Income', 'report_type' => 'income', 'normal_balance_type' => 'C', 'group_nature' => 'indirect_income'],
                            ['name' => 'Discount Received', 'report_type' => 'income', 'normal_balance_type' => 'C', 'group_nature' => 'indirect_income'],
                            ['name' => 'Gain on Sale of Assets', 'report_type' => 'income', 'normal_balance_type' => 'C', 'group_nature' => 'indirect_income'],
                            ['name' => 'Foreign Exchange Gain', 'report_type' => 'income', 'normal_balance_type' => 'C', 'group_nature' => 'indirect_income'],
                            ['name' => 'Miscellaneous Income', 'report_type' => 'income', 'normal_balance_type' => 'C', 'group_nature' => 'indirect_income'],
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Expenses',
                'report_type' => 'expense',
                'normal_balance_type' => 'D',
                'group_nature' => 'indirect_expense',
                'children' => [
                    [
                        'name' => 'Purchase',
                        'report_type' => 'expense',
                        'normal_balance_type' => 'D',
                        'group_nature' => 'purchase',
                        'children' => [
                            ['name' => 'Local Taxable Purchase', 'report_type' => 'expense', 'normal_balance_type' => 'D', 'group_nature' => 'purchase'],
                            ['name' => 'Local Non-VAT Purchase', 'report_type' => 'expense', 'normal_balance_type' => 'D', 'group_nature' => 'purchase'],
                            ['name' => 'Exempt Purchase', 'report_type' => 'expense', 'normal_balance_type' => 'D', 'group_nature' => 'purchase'],
                            ['name' => 'Zero Rated Purchase', 'report_type' => 'expense', 'normal_balance_type' => 'D', 'group_nature' => 'purchase'],
                            ['name' => 'Import Purchase', 'report_type' => 'expense', 'normal_balance_type' => 'D', 'group_nature' => 'purchase'],
                            ['name' => 'Service Purchase', 'report_type' => 'expense', 'normal_balance_type' => 'D', 'group_nature' => 'purchase'],
                            ['name' => 'Capital Purchase', 'report_type' => 'asset', 'normal_balance_type' => 'D', 'group_nature' => 'fixed_asset'],
                            ['name' => 'Purchase Return', 'report_type' => 'expense', 'normal_balance_type' => 'C', 'group_nature' => 'purchase'],
                        ],
                    ],
                    [
                        'name' => 'Direct Expenses',
                        'report_type' => 'expense',
                        'normal_balance_type' => 'D',
                        'group_nature' => 'direct_expense',
                        'children' => [
                            ['name' => 'Freight Inward', 'report_type' => 'expense', 'normal_balance_type' => 'D', 'group_nature' => 'direct_expense'],
                            ['name' => 'Carriage Inward', 'report_type' => 'expense', 'normal_balance_type' => 'D', 'group_nature' => 'direct_expense'],
                            ['name' => 'Loading and Unloading', 'report_type' => 'expense', 'normal_balance_type' => 'D', 'group_nature' => 'direct_expense'],
                            ['name' => 'Packing Expense', 'report_type' => 'expense', 'normal_balance_type' => 'D', 'group_nature' => 'direct_expense'],
                            ['name' => 'Customs Duty', 'report_type' => 'expense', 'normal_balance_type' => 'D', 'group_nature' => 'customs'],
                            ['name' => 'Import Duty', 'report_type' => 'expense', 'normal_balance_type' => 'D', 'group_nature' => 'customs'],
                            ['name' => 'Clearing Charge', 'report_type' => 'expense', 'normal_balance_type' => 'D', 'group_nature' => 'customs'],
                            ['name' => 'Import VAT Expense', 'report_type' => 'expense', 'normal_balance_type' => 'D', 'group_nature' => 'vat'],
                            ['name' => 'Excise Duty Expense', 'report_type' => 'expense', 'normal_balance_type' => 'D', 'group_nature' => 'excise'],
                            ['name' => 'Labour Charges', 'report_type' => 'expense', 'normal_balance_type' => 'D', 'group_nature' => 'direct_expense'],
                            ['name' => 'Manufacturing Expenses', 'report_type' => 'expense', 'normal_balance_type' => 'D', 'group_nature' => 'direct_expense'],
                        ],
                    ],
                    [
                        'name' => 'Indirect Expenses',
                        'report_type' => 'expense',
                        'normal_balance_type' => 'D',
                        'group_nature' => 'indirect_expense',
                        'children' => [
                            ['name' => 'Salary Expense', 'report_type' => 'expense', 'normal_balance_type' => 'D', 'group_nature' => 'indirect_expense'],
                            ['name' => 'Wages Expense', 'report_type' => 'expense', 'normal_balance_type' => 'D', 'group_nature' => 'indirect_expense'],
                            ['name' => 'Rent Expense', 'report_type' => 'expense', 'normal_balance_type' => 'D', 'group_nature' => 'indirect_expense'],
                            ['name' => 'Electricity Expense', 'report_type' => 'expense', 'normal_balance_type' => 'D', 'group_nature' => 'indirect_expense'],
                            ['name' => 'Telephone and Internet', 'report_type' => 'expense', 'normal_balance_type' => 'D', 'group_nature' => 'indirect_expense'],
                            ['name' => 'Office Expense', 'report_type' => 'expense', 'normal_balance_type' => 'D', 'group_nature' => 'indirect_expense'],
                            ['name' => 'Printing and Stationery', 'report_type' => 'expense', 'normal_balance_type' => 'D', 'group_nature' => 'indirect_expense'],
                            ['name' => 'Repair and Maintenance', 'report_type' => 'expense', 'normal_balance_type' => 'D', 'group_nature' => 'indirect_expense'],
                            ['name' => 'Vehicle Expense', 'report_type' => 'expense', 'normal_balance_type' => 'D', 'group_nature' => 'indirect_expense'],
                            ['name' => 'Fuel Expense', 'report_type' => 'expense', 'normal_balance_type' => 'D', 'group_nature' => 'indirect_expense'],
                            ['name' => 'Travelling Expense', 'report_type' => 'expense', 'normal_balance_type' => 'D', 'group_nature' => 'indirect_expense'],
                            ['name' => 'Advertisement Expense', 'report_type' => 'expense', 'normal_balance_type' => 'D', 'group_nature' => 'indirect_expense'],
                            ['name' => 'Audit Fee', 'report_type' => 'expense', 'normal_balance_type' => 'D', 'group_nature' => 'indirect_expense'],
                            ['name' => 'Legal and Professional Fee', 'report_type' => 'expense', 'normal_balance_type' => 'D', 'group_nature' => 'indirect_expense'],
                            ['name' => 'Bank Charges', 'report_type' => 'expense', 'normal_balance_type' => 'D', 'group_nature' => 'indirect_expense'],
                            ['name' => 'Interest Expense', 'report_type' => 'expense', 'normal_balance_type' => 'D', 'group_nature' => 'indirect_expense'],
                            ['name' => 'Discount Allowed', 'report_type' => 'expense', 'normal_balance_type' => 'D', 'group_nature' => 'indirect_expense'],
                            ['name' => 'Depreciation Expense', 'report_type' => 'expense', 'normal_balance_type' => 'D', 'group_nature' => 'indirect_expense'],
                            ['name' => 'Bad Debt Expense', 'report_type' => 'expense', 'normal_balance_type' => 'D', 'group_nature' => 'indirect_expense'],
                            ['name' => 'Foreign Exchange Loss', 'report_type' => 'expense', 'normal_balance_type' => 'D', 'group_nature' => 'indirect_expense'],
                            ['name' => 'Penalty and Fine', 'report_type' => 'expense', 'normal_balance_type' => 'D', 'group_nature' => 'indirect_expense'],
                            ['name' => 'Miscellaneous Expense', 'report_type' => 'expense', 'normal_balance_type' => 'D', 'group_nature' => 'indirect_expense'],
                        ],
                    ],
                ],
            ],
        ];
    }
}
