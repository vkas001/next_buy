<?php

namespace Ibiz\Modules\Accounting\Database\Seeders;

use Database\Seeders\Tenant\Concerns\SeederSupport;
use Database\Seeders\Tenant\SeedReport;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class VoucherTypeSeeder extends Seeder
{
    use SeederSupport;

    /**
     * Canonical voucher classes. Referenced by VoucherTypeController to
     * protect seeded codes from rename/delete.
     *
     * @var array<int, array{name: string, code: string, nature: string}>
     */
    public const TYPES = [
        ['name' => 'Journal Voucher', 'code' => 'JV', 'nature' => 'journal'],
        ['name' => 'Payment Voucher', 'code' => 'PV', 'nature' => 'payment'],
        ['name' => 'Receipt Voucher', 'code' => 'RV', 'nature' => 'receipt'],
        ['name' => 'Contra Voucher', 'code' => 'CV', 'nature' => 'contra'],
        ['name' => 'Sales Voucher', 'code' => 'SV', 'nature' => 'sales'],
        ['name' => 'Sales Return Voucher', 'code' => 'SR', 'nature' => 'sales_return'],
        ['name' => 'Purchase Voucher', 'code' => 'PUR', 'nature' => 'purchase'],
        ['name' => 'Purchase Return Voucher', 'code' => 'PR', 'nature' => 'purchase_return'],
        ['name' => 'Debit Note', 'code' => 'DN', 'nature' => 'debit_note'],
        ['name' => 'Credit Note', 'code' => 'CN', 'nature' => 'credit_note'],
        ['name' => 'Opening Balance Voucher', 'code' => 'OB', 'nature' => 'opening_balance'],
        ['name' => 'Stock Adjustment Voucher', 'code' => 'SA', 'nature' => 'stock_adjustment'],
        ['name' => 'Expense Voucher', 'code' => 'EXP', 'nature' => 'expense'],
        ['name' => 'Income Voucher', 'code' => 'INC', 'nature' => 'income'],
    ];

    public function run(): void
    {
        if (! $this->hasTable('voucher_types')) {
            return;
        }

        $globalNameUnique = $this->hasSingleColumnUniqueIndex('voucher_types', 'name');
        $companyIds = $this->companyIds();
        if ($globalNameUnique) {
            $companyIds = array_slice($companyIds, 0, 1);
        }

        foreach ($companyIds as $companyId) {
            foreach ($this->types() as $row) {
                $scope = ['name' => $row['name']];
                if (! $globalNameUnique && $this->hasColumn('voucher_types', 'company_id') && $companyId !== null) {
                    $scope['company_id'] = $companyId;
                }

                $payload = $this->filterColumns('voucher_types', array_merge($scope, [
                    'company_id' => $companyId,
                    'code' => $row['code'],
                    'nature' => $row['nature'],
                    'prefix' => $row['code'],
                    'numbering_method' => 'auto',
                    'reset_period' => 'fiscal_year',
                    'default_account_id' => null,
                    'is_default' => $row['name'] === 'Journal Voucher',
                    'is_system' => true,
                    'is_active' => true,
                    'description' => $row['name'],
                ], $this->timestampsIfPresent('voucher_types')));

                DB::table('voucher_types')->updateOrInsert($scope, $payload);
                SeedReport::addSeededTable('voucher_types');
            }
        }
    }

    /**
     * @return array<int, array{name: string, code: string, nature: string}>
     */
    protected function types(): array
    {
        return self::TYPES;
    }
}
