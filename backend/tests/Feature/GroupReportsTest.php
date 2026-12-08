<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

/**
 * Group Consolidated Reports (Owner Console) feature coverage.
 *
 * Provisions TWO company sqlite databases alongside the tenant database,
 * seeds per-company ledgers (openings + vouchers), and asserts the
 * consolidated endpoints sum across companies, enforce owner-only access,
 * degrade gracefully for unprovisioned companies, and never leak the
 * company connection config after a request.
 */
class GroupReportsTest extends TenantTestCase
{
    protected Company $companyTwo;

    protected Company $companyUnprovisioned;

    /**
     * Tenant account ids keyed by fixture key.
     *
     * @var array<string, int>
     */
    protected array $accountIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withinTenant(function () {
            $this->managementUser->forceFill(['can_manage_all_companies' => true])->save();

            $this->companyTwo = Company::create([
                'name' => 'Second Company',
                'date_type' => 'AD',
            ]);

            $this->companyUnprovisioned = Company::create([
                'name' => 'Ghost Company',
                'date_type' => 'AD',
            ]);
        });

        $this->provisionCompanyDatabase($this->company->id);
        $this->provisionCompanyDatabase($this->companyTwo->id);

        $this->withinTenant(function () {
            $this->seedChartOfAccounts();
        });

        // Company 1: opening 100.00 cash / capital; credit sale 500.00
        // (2026-03-10) and cash purchase 300.00 (2026-04-01).
        $this->withCompanyConnection($this->company->id, function () {
            $this->seedCompanyLedger([
                'cash' => [10000, 'D'],
                'capital' => [10000, 'C'],
            ], [
                [
                    'date' => '2026-03-10',
                    'number' => 'JV-C1-001',
                    'lines' => [
                        ['ar', 'D', 50000],
                        ['sales', 'C', 50000],
                    ],
                ],
                [
                    'date' => '2026-04-01',
                    'number' => 'JV-C1-002',
                    'lines' => [
                        ['purchase', 'D', 30000],
                        ['cash', 'C', 30000],
                    ],
                ],
            ]);
        });

        // Company 2: opening 50.00 cash / capital; cash sale 200.00
        // (2026-05-05).
        $this->withCompanyConnection($this->companyTwo->id, function () {
            $this->seedCompanyLedger([
                'cash' => [5000, 'D'],
                'capital' => [5000, 'C'],
            ], [
                [
                    'date' => '2026-05-05',
                    'number' => 'JV-C2-001',
                    'lines' => [
                        ['cash', 'D', 20000],
                        ['sales', 'C', 20000],
                    ],
                ],
            ]);
        });

        // The request-time fan-out configures the company connection itself;
        // start from a clean slate so leakage is observable.
        config()->offsetUnset('database.connections.company');
        DB::purge('company');
        Cache::clear();
    }

    protected function tearDown(): void
    {
        foreach (glob(database_path('ibiz_test_c*')) ?: [] as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    public function test_owner_gets_consolidated_trial_balance_with_per_company_columns(): void
    {
        $response = $this->actingAsManagementUser()
            ->getJson('/api/tenant/group/trial-balance?as_of=2026-06-30');

        $response->assertOk()->assertJsonPath('success', true);

        $data = $response->json('data');

        $this->assertSame([1, 2, 3], array_column($data['companies'], 'id'));

        // Consolidated totals balance exactly.
        $this->assertSame(105000, $data['totals']['debits']);
        $this->assertSame(105000, $data['totals']['credits']);
        $this->assertSame(0, $data['totals']['difference']);

        $rowsByAccountName = collect($data['rows'])->keyBy('name');

        $cash = $rowsByAccountName['Cash in Hand'];
        $this->assertSame(['1' => -20000, '2' => 25000], $cash['per_company']);
        $this->assertSame(5000, $cash['total']);
        $this->assertSame('asset', $cash['group_nature']);

        $receivable = $rowsByAccountName['Trade Receivables'];
        $this->assertSame(['1' => 50000], $receivable['per_company']);
        $this->assertSame(50000, $receivable['total']);

        $capital = $rowsByAccountName['Owners Capital'];
        $this->assertSame('equity', $capital['group_nature']);
        $this->assertSame(['1' => 10000, '2' => 5000], $capital['per_company']);
        $this->assertSame(15000, $capital['total']);

        $sales = $rowsByAccountName['Sales Revenue'];
        $this->assertSame('income', $sales['group_nature']);
        $this->assertSame(['1' => 50000, '2' => 20000], $sales['per_company']);
        $this->assertSame(70000, $sales['total']);
    }

    public function test_profit_loss_sums_period_activity_across_companies(): void
    {
        $response = $this->actingAsManagementUser()
            ->getJson('/api/tenant/group/profit-loss?from=2026-03-01&to=2026-06-30');

        $response->assertOk();

        $rowsByName = collect($response->json('data.rows'))->keyBy('name');

        $sales = $rowsByName['Sales Revenue'];
        $this->assertSame(['1' => 50000, '2' => 20000], $sales['per_company']);
        $this->assertSame(70000, $sales['total']);

        $purchase = $rowsByName['Local Purchases'];
        $this->assertSame(['1' => 30000], $purchase['per_company']);
        $this->assertSame(30000, $purchase['total']);

        // Openings must not leak into the period report.
        $this->assertArrayNotHasKey('Cash in Hand', $rowsByName->all());
    }

    public function test_balance_sheet_balances_with_computed_current_year_earnings(): void
    {
        $response = $this->actingAsManagementUser()
            ->getJson('/api/tenant/group/balance-sheet?as_of=2026-06-30');

        $response->assertOk();

        $data = $response->json('data');
        $rowsByName = collect($data['rows'])->keyBy('name');

        $assetsTotal = (int) ($rowsByName['Cash in Hand']['total'] ?? 0)
            + (int) ($rowsByName['Trade Receivables']['total'] ?? 0);

        $earnings = $rowsByName['Current Year Earnings'];
        $this->assertTrue((bool) ($earnings['computed'] ?? false));
        $this->assertSame(40000, $earnings['total']); // C1: 20k + C2: 20k profit

        $equityTotal = (int) ($rowsByName['Owners Capital']['total'] ?? 0) + (int) $earnings['total'];

        $this->assertSame($assetsTotal, $equityTotal); // no liabilities seeded
    }

    public function test_kpis_report_revenue_receivables_payables_and_cash(): void
    {
        $response = $this->actingAsManagementUser()
            ->getJson('/api/tenant/group/kpis?from=2026-04-01&to=2026-06-30');

        $response->assertOk();

        $kpis = $response->json('data.kpis');

        // March sale excluded by the window; May sale included.
        $this->assertSame(20000, $kpis['revenue']['total']);
        $this->assertSame(50000, $kpis['receivables']['total']);
        $this->assertSame(0, $kpis['payables']['total']);
        $this->assertSame(5000, $kpis['cash_bank']['total']);
    }

    public function test_unprovisioned_company_is_skipped_with_a_warning(): void
    {
        $response = $this->actingAsManagementUser()
            ->getJson('/api/tenant/group/trial-balance?as_of=2026-06-30');

        $response->assertOk();

        $warnings = $response->json('data.warnings');
        $ghostWarnings = array_filter(
            $warnings,
            fn (array $warning) => (int) $warning['company_id'] === $this->companyUnprovisioned->id
        );

        $this->assertCount(1, $ghostWarnings);
        $this->assertSame('database_unavailable', reset($ghostWarnings)['reason']);

        // Consolidated figures still cover the provisioned companies only.
        $this->assertSame(105000, $response->json('data.totals.debits'));
    }

    public function test_non_owner_gets_403(): void
    {
        $nonOwnerToken = $this->withinTenant(function () {
            $user = User::factory()->create([
                'name' => 'Regular Mgmt',
                'username' => 'regularmgmt',
                'email' => 'regular@example.com',
                'is_active' => true,
            ]);

            $token = $user->createToken('auth_token');
            $token->token->forceFill(['tenant_id' => $this->tenant->id])->save();

            return $token->accessToken;
        });

        $this->withHeader('X-Tenant-ID', $this->tenant->id)
            ->withToken($nonOwnerToken)
            ->getJson('/api/tenant/group/trial-balance?as_of=2026-06-30')
            ->assertStatus(403)
            ->assertJsonPath('error', 'forbidden');
    }

    public function test_unauthenticated_request_is_rejected_with_401(): void
    {
        $this->withHeader('X-Tenant-ID', $this->tenant->id)
            ->getJson('/api/tenant/group/trial-balance?as_of=2026-06-30')
            ->assertStatus(401);
    }

    public function test_invalid_parameters_are_rejected_with_generic_422(): void
    {
        $this->actingAsManagementUser()
            ->getJson('/api/tenant/group/trial-balance')
            ->assertStatus(422)
            ->assertJsonPath('message', 'The report parameters are invalid.');

        $this->actingAsManagementUser()
            ->getJson('/api/tenant/group/trial-balance?as_of=2099-01-01')
            ->assertStatus(422)
            ->assertJsonPath('message', 'The report parameters are invalid.');

        $this->actingAsManagementUser()
            ->getJson('/api/tenant/group/profit-loss?from=2026-06-30&to=2026-03-01')
            ->assertStatus(422)
            ->assertJsonPath('message', 'The report parameters are invalid.');
    }

    public function test_stale_company_header_does_not_poison_group_reports(): void
    {
        $response = $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) $this->companyTwo->id)
            ->getJson('/api/tenant/group/trial-balance?as_of=2026-06-30');

        // The header is ignored (tenant-scope route): both companies are
        // consolidated and totals still balance.
        $response->assertOk();
        $this->assertSame(0, $response->json('data.totals.difference'));
        $this->assertCount(3, $response->json('data.companies'));
    }

    public function test_company_connection_config_is_restored_after_request(): void
    {
        $this->actingAsManagementUser()
            ->getJson('/api/tenant/group/trial-balance?as_of=2026-06-30')
            ->assertOk();

        $this->assertNull(config('database.connections.company'));
    }

    // -------------------------------------------------------------------------
    // Fixtures
    // -------------------------------------------------------------------------

    /**
     * Create a sqlite company database and run the ledger-relevant migration
     * folders against it.
     */
    protected function provisionCompanyDatabase(int $companyId): void
    {
        $this->withCompanyConnection($companyId, function (): void {
            Artisan::call('migrate', [
                '--database' => 'company',
                '--path' => [
                    database_path('migrations/tenant/01_company'),
                    base_path('packages/modules/masters/database/migrations/company'),
                    base_path('packages/modules/accounting/database/migrations/company'),
                ],
                '--force' => true,
                '--realpath' => true,
            ]);
        });
    }

    /**
     * Run a callback with the `company` connection pointed at one company's
     * sqlite database (mirrors the runtime fan-out configuration).
     */
    protected function withCompanyConnection(int $companyId, \Closure $callback): mixed
    {
        config(['database.connections.company' => [
            'driver' => 'sqlite',
            'database' => database_path('ibiz_test_c'.$companyId),
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]]);

        DB::purge('company');

        try {
            return $callback();
        } finally {
            DB::purge('company');
        }
    }

    /**
     * Seed the tenant-wide chart of accounts used by all fixtures.
     */
    protected function seedChartOfAccounts(): void
    {
        $tenant = DB::connection('tenant');

        $groups = [
            'cash' => ['Cash-in-Hand', 'asset', 'D', 10],
            'ar' => ['Accounts Receivable / Sundry Debtors', 'asset', 'D', 20],
            'capital' => ['Equity / Capital', 'equity', 'C', 30],
            'sales' => ['Sales', 'income', 'C', 40],
            'purchase' => ['Purchase', 'expense', 'D', 50],
        ];

        $groupIds = [];
        foreach ($groups as $key => [$name, $nature, $normal, $order]) {
            $groupIds[$key] = $tenant->table('account_groups')->insertGetId([
                'name' => $name,
                'alias' => $key.'_group',
                'code' => 'G-'.$key,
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
            'cash' => ['Cash in Hand', $groupIds['cash']],
            'ar' => ['Trade Receivables', $groupIds['ar']],
            'capital' => ['Owners Capital', $groupIds['capital']],
            'sales' => ['Sales Revenue', $groupIds['sales']],
            'purchase' => ['Local Purchases', $groupIds['purchase']],
        ];

        foreach ($accounts as $key => [$name, $groupId]) {
            $this->accountIds[$key] = $tenant->table('accounts')->insertGetId([
                'name' => $name,
                'code' => 'A-'.strtoupper($key),
                'account_group_id' => $groupId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Seed openings + vouchers into the currently-configured company DB.
     *
     * @param  array<string, array{0: int, 1: string}>  $openings
     * @param  array<int, array{date: string, number: string, lines: array<int, array{0: string, 1: string, 2: int}>}>  $vouchers
     */
    protected function seedCompanyLedger(array $openings, array $vouchers): void
    {
        $company = DB::connection('company');

        $fiscalYearId = $company->table('fiscal_years')->insertGetId([
            'rank' => 1,
            'name' => 'FY 2082/83',
            'code' => 'FY82',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'is_current' => true,
            'allow_entry' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $voucherTypeId = $company->table('voucher_types')->insertGetId([
            'code' => 'JV',
            'name' => 'Journal Voucher',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $bridgeIds = [];
        foreach ($this->accountIds as $key => $accountId) {
            $bridgeIds[$key] = $company->table('company_accounts')->insertGetId([
                'account_id' => $accountId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        foreach ($openings as $key => [$amount, $type]) {
            $company->table('account_balances')->insert([
                'company_account_id' => $bridgeIds[$key],
                'fiscal_year_id' => $fiscalYearId,
                'opening_balance' => $amount,
                'opening_balance_type' => $type,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        foreach ($vouchers as $voucher) {
            $voucherId = $company->table('vouchers')->insertGetId([
                'voucher_type_id' => $voucherTypeId,
                'number' => $voucher['number'],
                'reference' => $voucher['number'],
                'date' => $voucher['date'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($voucher['lines'] as [$key, $type, $amount]) {
                $company->table('voucher_details')->insert([
                    'voucher_id' => $voucherId,
                    'company_account_id' => $bridgeIds[$key],
                    'type' => $type,
                    'amount' => $amount,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }
}
