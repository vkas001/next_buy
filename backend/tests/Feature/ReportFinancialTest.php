<?php

declare(strict_types=1);

namespace Tests\Feature;

use Ibiz\Modules\Reports\Services\BalanceSheetReport;
use Ibiz\Modules\Reports\Services\ProfitLossReport;
use Ibiz\Modules\Reports\Services\VatSummaryReport;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

/**
 * Reports — financial providers (P&L, balance sheet, VAT summary).
 *
 * Provisions a real sqlite company database alongside the tenant chart of
 * accounts, seeds a balanced ledger (a credit sale of 100000 and a cash expense
 * of 50000) plus one posted sales document (taxable 100000, VAT 13000), and
 * asserts the net result, the accounting equation, and the output-VAT totals.
 */
class ReportFinancialTest extends TenantTestCase
{
    private int $companyId;

    /** @var array<string, int> tenant account ids keyed by fixture key */
    private array $accountIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->companyId = (int) $this->company->id;

        $this->provisionCompanyDatabase();
        $this->seedChartOfAccounts();
        $this->seedCompanyLedger();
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

    public function test_profit_loss_net_is_income_minus_expense(): void
    {
        $data = $this->report(fn (): array => app(ProfitLossReport::class)
            ->build('2026-01-01', '2026-01-31'));

        $this->assertSame(100000, $data['totals']['income']);
        $this->assertSame(50000, $data['totals']['expense']);
        $this->assertSame(50000, $data['totals']['net']);

        $this->assertSame(['SALES'], array_column($data['income'], 'code'));
        $this->assertSame(['EXP'], array_column($data['expenses'], 'code'));
    }

    public function test_balance_sheet_is_balanced_and_folds_period_result_into_equity(): void
    {
        $data = $this->report(fn (): array => app(BalanceSheetReport::class)
            ->build('2026-01-31'));

        $this->assertSame(
            $data['totals']['assets'],
            $data['totals']['liabilities'] + $data['totals']['equity'],
        );
        $this->assertSame($data['totals']['assets'], $data['totals']['liabilities_and_equity']);

        // A/R 100000 less cash credit 50000 = 50000 assets; equity is the
        // 50000 current-period earnings.
        $this->assertSame(50000, $data['totals']['assets']);
        $this->assertSame(0, $data['totals']['liabilities']);
        $this->assertSame(50000, $data['totals']['equity']);
        $this->assertContains('Current Period Earnings', array_column($data['equity'], 'name'));
    }

    public function test_vat_summary_aggregates_posted_sales_output_vat(): void
    {
        $data = $this->report(fn (): array => app(VatSummaryReport::class)
            ->build('2026-01-01', '2026-01-31'));

        $this->assertSame(100000, $data['output']['taxable']);
        $this->assertSame(13000, $data['output']['vat']);
        $this->assertSame(0, $data['input']['taxable']);
        $this->assertSame(0, $data['input']['vat']);
        $this->assertSame(13000, $data['net_vat']);

        $this->assertCount(1, $data['rows']);
        $this->assertSame('2026-01', $data['rows'][0]['period']);
        $this->assertSame(13000, $data['rows'][0]['output_vat']);
        $this->assertNotNull($data['note']);
    }

    /**
     * Run a report closure inside the tenant context with the active company.
     *
     * @param  callable(): array<string, mixed>  $callback
     * @return array<string, mixed>
     */
    private function report(callable $callback): array
    {
        return $this->withinTenant(function () use ($callback): array {
            config(['tenant.company_id' => $this->companyId]);

            return $callback();
        });
    }

    /**
     * Seed the tenant-wide chart of accounts the financial reports section by.
     */
    private function seedChartOfAccounts(): void
    {
        $this->withinTenant(function (): void {
            $tenant = DB::connection('tenant');

            $groups = [
                'cash' => ['Cash-in-Hand', 'asset', 'D', 10],
                'ar' => ['Accounts Receivable', 'asset', 'D', 20],
                'capital' => ['Equity / Capital', 'equity', 'C', 30],
                'sales' => ['Sales', 'income', 'C', 40],
                'expense' => ['Operating Expenses', 'expense', 'D', 50],
            ];

            $groupIds = [];
            foreach ($groups as $key => [$name, $nature, $normal, $order]) {
                $groupIds[$key] = (int) $tenant->table('account_groups')->insertGetId([
                    'name' => $name,
                    'alias' => $key.'_group',
                    'code' => 'G-'.strtoupper($key),
                    'group_nature' => $nature,
                    'normal_balance_type' => $normal,
                    'display_order' => $order,
                    'path' => '/'.$key.'/',
                    'depth' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $accounts = [
                'cash' => ['Cash in Hand', $groupIds['cash'], 'CASH'],
                'ar' => ['Trade Receivables', $groupIds['ar'], 'AR'],
                'capital' => ['Owners Capital', $groupIds['capital'], 'CAPITAL'],
                'sales' => ['Sales Revenue', $groupIds['sales'], 'SALES'],
                'expense' => ['General Expense', $groupIds['expense'], 'EXP'],
            ];

            foreach ($accounts as $key => [$name, $groupId, $code]) {
                $this->accountIds[$key] = (int) $tenant->table('accounts')->insertGetId([
                    'name' => $name,
                    'code' => 'A-'.$code,
                    'account_group_id' => $groupId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    /**
     * Seed company account bridges, a balanced sale + expense, and a posted
     * sales document into the provisioned company database.
     */
    private function seedCompanyLedger(): void
    {
        $this->withinTenant(function (): void {
            $company = DB::connection('company');

            $bridge = [];
            $codes = ['cash' => 'CASH', 'ar' => 'AR', 'capital' => 'CAPITAL', 'sales' => 'SALES', 'expense' => 'EXP'];
            foreach ($this->accountIds as $key => $accountId) {
                $bridge[$key] = (int) $company->table('company_accounts')->insertGetId([
                    'account_id' => $accountId,
                    'code' => $codes[$key] ?? strtoupper($key),
                    'alias' => ucfirst($key),
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $voucherTypeId = (int) $company->table('voucher_types')->insertGetId([
                'name' => 'Journal', 'code' => 'JRN', 'is_active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);

            // Sale: Dr A/R 100000, Cr Sales 100000.
            $saleId = (int) $company->table('vouchers')->insertGetId([
                'voucher_type_id' => $voucherTypeId, 'number' => 'V-1', 'date' => '2026-01-15',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $company->table('voucher_details')->insert([
                ['voucher_id' => $saleId, 'company_account_id' => $bridge['ar'], 'type' => 'D', 'amount' => 100000, 'created_at' => now(), 'updated_at' => now()],
                ['voucher_id' => $saleId, 'company_account_id' => $bridge['sales'], 'type' => 'C', 'amount' => 100000, 'created_at' => now(), 'updated_at' => now()],
            ]);

            // Expense: Dr Expense 50000, Cr Cash 50000.
            $expenseId = (int) $company->table('vouchers')->insertGetId([
                'voucher_type_id' => $voucherTypeId, 'number' => 'V-2', 'date' => '2026-01-20',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $company->table('voucher_details')->insert([
                ['voucher_id' => $expenseId, 'company_account_id' => $bridge['expense'], 'type' => 'D', 'amount' => 50000, 'created_at' => now(), 'updated_at' => now()],
                ['voucher_id' => $expenseId, 'company_account_id' => $bridge['cash'], 'type' => 'C', 'amount' => 50000, 'created_at' => now(), 'updated_at' => now()],
            ]);

            // Posted sales document: taxable 100000, output VAT 13000.
            $company->table('sales_documents')->insert([
                'document_number' => 'INV-1',
                'document_status' => 'posted',
                'document_date' => '2026-01-15',
                'subtotal' => 100000,
                'tax_amount' => 13000,
                'total_amount' => 113000,
                'created_by_user_id' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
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
                database_path('migrations/tenant/12_promotion'),
                database_path('migrations/tenant/14_terminal'),
                base_path('packages/modules/accounting/database/migrations/company'),
                base_path('packages/modules/inventory/database/migrations/company'),
                base_path('packages/modules/masters/database/migrations/company'),
                base_path('packages/modules/tax/database/migrations/company'),
                base_path('packages/modules/sales/database/migrations/company'),
            ],
            '--force' => true,
            '--realpath' => true,
        ]);
        DB::purge('company');
    }
}
