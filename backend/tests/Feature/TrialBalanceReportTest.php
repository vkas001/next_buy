<?php

declare(strict_types=1);

namespace Tests\Feature;

use Ibiz\Modules\Reports\Services\TrialBalanceReport;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

/**
 * Reports — trial balance data provider: per-account opening + period
 * movement + closing, balanced when the ledger balances.
 */
class TrialBalanceReportTest extends TenantTestCase
{
    private int $companyId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->companyId = (int) $this->company->id;

        $this->provisionCompanyDatabase();
    }

    protected function tearDown(): void
    {
        DB::purge('company');
        config()->offsetUnset('database.connections.company');

        foreach (glob(database_path('ibiz_test_c*')) ?: [] as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    public function test_trial_balance_totals_are_balanced_and_net_by_side(): void
    {
        $ids = $this->withinCompany(function (): array {
            $db = DB::connection('company');

            $cash = (int) $db->table('company_accounts')->insertGetId([
                'account_id' => 1, 'code' => 'CASH', 'alias' => 'Cash', 'is_active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $sales = (int) $db->table('company_accounts')->insertGetId([
                'account_id' => 2, 'code' => 'SALES', 'alias' => 'Sales', 'is_active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);

            $voucherTypeId = (int) $db->table('voucher_types')->insertGetId([
                'name' => 'Journal', 'code' => 'JRN', 'is_active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);

            // Debit Cash 100000, Credit Sales 100000.
            $voucherId = (int) $db->table('vouchers')->insertGetId([
                'voucher_type_id' => $voucherTypeId, 'number' => 'V-1', 'date' => '2026-01-15',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $db->table('voucher_details')->insert([
                ['voucher_id' => $voucherId, 'company_account_id' => $cash, 'type' => 'D', 'amount' => 100000, 'created_at' => now(), 'updated_at' => now()],
                ['voucher_id' => $voucherId, 'company_account_id' => $sales, 'type' => 'C', 'amount' => 100000, 'created_at' => now(), 'updated_at' => now()],
            ]);

            return ['cash' => $cash, 'sales' => $sales];
        });

        $data = $this->getReport();

        $this->assertSame(100000, $data['totals']['period_debit']);
        $this->assertSame(100000, $data['totals']['period_credit']);
        $this->assertSame(100000, $data['totals']['closing_debit']);
        $this->assertSame(100000, $data['totals']['closing_credit']);

        $rows = collect($data['rows'])->keyBy('code');
        $this->assertSame(100000, $rows['CASH']['closing_debit']);
        $this->assertSame(0, $rows['CASH']['closing_credit']);
        $this->assertSame(100000, $rows['SALES']['closing_credit']);
    }

    private function getReport(): array
    {
        return $this->withinTenant(function (): array {
            config(['tenant.company_id' => $this->companyId]);

            return app(TrialBalanceReport::class)
                ->build('2026-01-01', '2026-01-31');
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function withinCompany(callable $callback): mixed
    {
        return $this->withinTenant(function () use ($callback): mixed {
            config(['tenant.company_id' => $this->companyId]);

            return $callback();
        });
    }

    private function provisionCompanyDatabase(): void
    {
        $dbPath = database_path('ibiz_test_c'.$this->companyId);
        if (! is_file($dbPath)) {
            touch($dbPath);
        }

        config([
            'database.connections.company' => [
                'driver' => 'sqlite',
                'database' => $dbPath,
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);
        DB::purge('company');

        Artisan::call('migrate', [
            '--database' => 'company',
            '--path' => [
                database_path('migrations/tenant/00_foundation'),
                database_path('migrations/tenant/01_company'),
                base_path('packages/modules/accounting/database/migrations/company'),
                base_path('packages/modules/masters/database/migrations/company'),
                base_path('packages/modules/tax/database/migrations/company'),
            ],
            '--force' => true,
            '--realpath' => true,
        ]);
        DB::purge('company');
    }
}
