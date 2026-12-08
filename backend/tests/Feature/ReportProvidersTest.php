<?php

declare(strict_types=1);

namespace Tests\Feature;

use Ibiz\Modules\Reports\Services\CashBookReport;
use Ibiz\Modules\Reports\Services\DayBookReport;
use Ibiz\Modules\Reports\Services\IrdStatutoryReports;
use Ibiz\Modules\Reports\Services\LedgerReport;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

/**
 * Reports — ledger / day book / cash book data providers over a seeded company
 * database: running balances, balanced totals, and the cash/bank heuristic.
 */
class ReportProvidersTest extends TenantTestCase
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

    public function test_ledger_report_has_opening_rows_running_balance_and_totals(): void
    {
        ['cash' => $cash, 'sales' => $sales] = $this->seedVoucher();

        $cashLedger = $this->withinCompany(
            fn (): array => app(LedgerReport::class)->build($cash, '2026-01-01', '2026-01-31'),
        );

        $this->assertSame(['debit' => 0, 'credit' => 0], $cashLedger['opening']);
        $this->assertSame('CASH', $cashLedger['account']['code']);
        $this->assertCount(1, $cashLedger['rows']);
        $this->assertSame(100000, $cashLedger['rows'][0]['debit']);
        $this->assertSame(0, $cashLedger['rows'][0]['credit']);
        $this->assertSame(100000, $cashLedger['rows'][0]['balance']);
        $this->assertSame(['debit' => 100000, 'credit' => 0], $cashLedger['totals']);

        $salesLedger = $this->withinCompany(
            fn (): array => app(LedgerReport::class)->build($sales, '2026-01-01', '2026-01-31'),
        );

        $this->assertSame(['debit' => 0, 'credit' => 0], $salesLedger['opening']);
        $this->assertSame(0, $salesLedger['rows'][0]['debit']);
        $this->assertSame(100000, $salesLedger['rows'][0]['credit']);
        $this->assertSame(-100000, $salesLedger['rows'][0]['balance']);
        $this->assertSame(['debit' => 0, 'credit' => 100000], $salesLedger['totals']);
    }

    public function test_day_book_totals_are_balanced_and_carry_all_lines(): void
    {
        $this->seedVoucher();

        $dayBook = $this->withinCompany(
            fn (): array => app(DayBookReport::class)->build('2026-01-01', '2026-01-31'),
        );

        $this->assertSame(100000, $dayBook['totals']['debit']);
        $this->assertSame(100000, $dayBook['totals']['credit']);
        $this->assertCount(1, $dayBook['rows']);
        $this->assertCount(2, $dayBook['rows'][0]['lines']);
        $this->assertSame(100000, $dayBook['rows'][0]['total_debit']);
        $this->assertSame(100000, $dayBook['rows'][0]['total_credit']);
    }

    public function test_cash_book_shows_only_the_cash_line(): void
    {
        $this->seedVoucher();

        $cashBook = $this->withinCompany(
            fn (): array => app(CashBookReport::class)->build('2026-01-01', '2026-01-31'),
        );

        $this->assertSame(['debit' => 0, 'credit' => 0], $cashBook['opening']);
        $this->assertCount(1, $cashBook['rows']);
        $this->assertCount(1, $cashBook['rows'][0]['lines']);
        $this->assertSame('CASH', $cashBook['rows'][0]['lines'][0]['account_code']);
        $this->assertSame(100000, $cashBook['rows'][0]['lines'][0]['debit']);
        $this->assertSame(0, $cashBook['rows'][0]['lines'][0]['credit']);
        $this->assertSame(['debit' => 100000, 'credit' => 0], $cashBook['totals']);
    }

    public function test_ird_statutory_reports_have_expected_shapes(): void
    {
        $annexure = $this->withinCompany(
            fn (): array => app(IrdStatutoryReports::class)->annexure13('2026-01-01', '2026-01-31'),
        );
        $this->assertSame('annexure_13', $annexure['register']);
        $this->assertSame(0, $annexure['output']['vat']);
        $this->assertSame(0, $annexure['net_vat']);
        $this->assertIsArray($annexure['rows']);

        $maskewari = $this->withinCompany(
            fn (): array => app(IrdStatutoryReports::class)->maskewari(null, '2026-01-31'),
        );
        $this->assertSame('maskewari', $maskewari['register']);

        $oneLakh = $this->withinCompany(
            fn (): array => app(IrdStatutoryReports::class)->oneLakhAbove('2026-01-01', '2026-01-31'),
        );
        $this->assertSame('one_lakh_above', $oneLakh['register']);
        $this->assertSame(10_000_000, $oneLakh['threshold_minor']);
        $this->assertSame([], $oneLakh['customers']);

        $tds = $this->withinCompany(
            fn (): array => app(IrdStatutoryReports::class)->tdsRegister(null, '2026-01-31'),
        );
        $this->assertSame('tds_register', $tds['register']);
        $this->assertSame([], $tds['rows']);
    }

    /**
     * Insert a balanced voucher (Dr Cash 100000 / Cr Sales 100000).
     *
     * @return array{cash: int, sales: int}
     */
    private function seedVoucher(): array
    {
        return $this->withinCompany(function (): array {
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
