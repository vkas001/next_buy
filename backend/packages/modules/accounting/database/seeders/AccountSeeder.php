<?php

namespace Ibiz\Modules\Accounting\Database\Seeders;

use Database\Seeders\Tenant\Concerns\SeederSupport;
use Database\Seeders\Tenant\SeedReport;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AccountSeeder extends Seeder
{
    use SeederSupport;

    public function run(): void
    {
        if (! $this->hasTable('accounts')) {
            return;
        }

        $systemAccounts = [
            ['name' => 'Sales',              'balance_type' => 'C', 'group' => 'Sales'],
            ['name' => 'Local Taxable Sales', 'balance_type' => 'C', 'group' => 'Local Taxable Sales'],
            ['name' => 'Local Non-VAT Sales', 'balance_type' => 'C', 'group' => 'Local Non-VAT Sales'],
            ['name' => 'Exempt Sales',        'balance_type' => 'C', 'group' => 'Exempt Sales'],
            ['name' => 'Zero Rated Sales',    'balance_type' => 'C', 'group' => 'Zero Rated Sales'],
            ['name' => 'Export Sales',        'balance_type' => 'C', 'group' => 'Export Sales'],
            ['name' => 'Service Sales',       'balance_type' => 'C', 'group' => 'Service Sales'],
            ['name' => 'Sales Return',        'balance_type' => 'D', 'group' => 'Sales Return'],
            ['name' => 'Output VAT',          'balance_type' => 'C', 'group' => 'Output VAT / VAT Payable'],
            ['name' => 'Output VAT / VAT Payable', 'balance_type' => 'C', 'group' => 'Output VAT / VAT Payable'],
            ['name' => 'VAT Payable to IRD',  'balance_type' => 'C', 'group' => 'VAT Payable to IRD'],
            ['name' => 'Purchase',            'balance_type' => 'D', 'group' => 'Purchase'],
            ['name' => 'Local Taxable Purchase', 'balance_type' => 'D', 'group' => 'Local Taxable Purchase'],
            ['name' => 'Local Non-VAT Purchase', 'balance_type' => 'D', 'group' => 'Local Non-VAT Purchase'],
            ['name' => 'Exempt Purchase',     'balance_type' => 'D', 'group' => 'Exempt Purchase'],
            ['name' => 'Zero Rated Purchase', 'balance_type' => 'D', 'group' => 'Zero Rated Purchase'],
            ['name' => 'Import Purchase',     'balance_type' => 'D', 'group' => 'Import Purchase'],
            ['name' => 'Service Purchase',    'balance_type' => 'D', 'group' => 'Service Purchase'],
            ['name' => 'Capital Purchase',    'balance_type' => 'D', 'group' => 'Capital Purchase'],
            ['name' => 'Purchase Return',     'balance_type' => 'C', 'group' => 'Purchase Return'],
            ['name' => 'Input VAT',           'balance_type' => 'D', 'group' => 'Input VAT / VAT Receivable'],
        ];

        $table = 'accounts';
        $linkTable = 'company_accounts';
        $hasLinkTable = $this->hasTable($linkTable);

        foreach ($this->companyIds() as $companyId) {
            foreach ($systemAccounts as $row) {
                $scope = ['name' => $row['name']];

                $code = Str::upper(Str::substr(Str::slug($row['name'], '_'), 0, 40));
                $existingAccountId = $this->accountIdByCode($code);

                // Seeded accounts must land under their chart group; without
                // this they are ungrouped and reports cannot section them.
                $groupId = $this->hasTable('account_groups')
                    ? DB::table('account_groups')->where('name', $row['group'])->value('id')
                    : null;

                $payload = [
                    'code' => $code,
                    'alias' => Str::slug($row['name'], '_'),
                    'print_name' => $row['name'],
                    'account_group_id' => $groupId,
                    'default_balance_type' => $row['balance_type'],
                    'is_system' => true,
                    'is_active' => true,
                ];

                if ($existingAccountId !== null) {
                    $finalPayload = $this->filterColumns($table, array_merge(
                        [
                            'account_group_id' => $groupId,
                            'default_balance_type' => $row['balance_type'],
                            'is_system' => true,
                            'is_active' => true,
                        ],
                        $this->timestampsIfPresent($table)
                    ));
                    DB::table($table)->where('id', $existingAccountId)->update($finalPayload);
                } else {
                    $finalPayload = $this->filterColumns($table, array_merge($scope, $payload, $this->timestampsIfPresent($table)));
                    DB::table($table)->updateOrInsert($scope, $finalPayload);
                    $existingAccountId = $this->accountIdByCode($code);
                }

                SeedReport::addSeededTable($table);

                if ($hasLinkTable && $companyId !== null) {
                    $accountId = $existingAccountId ?? $this->accountIdByCode($code);
                    if ($accountId !== null) {
                        $linkScope = $this->hasColumn($linkTable, 'code')
                            ? ['company_id' => $companyId, 'code' => $code]
                            : ['company_id' => $companyId, 'account_id' => $accountId];
                        $linkPayload = $this->filterColumns($linkTable, array_merge($linkScope, [
                            'account_id' => $accountId,
                            'code' => $code,
                            'is_active' => true,
                        ], $this->timestampsIfPresent($linkTable)));
                        DB::table($linkTable)->updateOrInsert($linkScope, $linkPayload);
                        SeedReport::addSeededTable($linkTable);
                    }
                }
            }
        }
    }

    private function accountIdByCode(string $code): ?int
    {
        if (! $this->hasColumn('accounts', 'code')) {
            return null;
        }

        $id = DB::table('accounts')
            ->where('code', $code)
            ->orderBy('id')
            ->value('id');

        return $id !== null ? (int) $id : null;
    }
}
