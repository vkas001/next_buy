<?php

namespace Tests\Feature;

use App\Services\Tenancy\CompanyDatabaseManager;
use Ibiz\Modules\Accounting\Models\Account;
use Ibiz\Modules\Accounting\Models\AccountGroup;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Mockery\MockInterface;
use Tests\TenantTestCase;

/**
 * The per-company chart of accounts endpoint. `company_accounts` and
 * `account_balances` live in the company database (sqlite here, mirroring
 * CompanyDatabaseManager's company migration set), while `accounts` /
 * `account_groups` are tenant-shared. The manager's MySQL-only `exists()`
 * probe is mocked so the sqlite company database reads as provisioned.
 */
class CompanyAccountsTest extends TenantTestCase
{
    use RefreshDatabase;

    private const TENANT_DB_PREFIX = 'ibiz_catest_';

    protected int $cashAccountId;

    protected int $bankAccountId;

    /**
     * Pin a class-unique tenant database prefix before the tenant is created,
     * so parallel runs cannot collide on the shared `database/ibiz_test` file.
     */
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        $app['config']->set('tenancy.database.prefix', self::TENANT_DB_PREFIX);

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->provisionCompanyDatabase((int) $this->company->id);
        $this->seedChartOfAccounts();
        $this->seedCompanyAccounts();
    }

    protected function tearDown(): void
    {
        DB::purge('company');
        config()->offsetUnset('database.connections.company');

        foreach (glob(database_path(self::TENANT_DB_PREFIX.'*')) ?: [] as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    public function test_accounts_returns_company_accounts_with_nested_account_and_group(): void
    {
        $this->mockCompanyDatabase(exists: true);

        $response = $this->actingAsManagementUser()
            ->getJson('/api/tenant/companies/'.$this->company->id.'/accounts');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.company_id', (int) $this->company->id)
            ->assertJsonPath('data.database.exists', true)
            ->assertJsonCount(2, 'data.accounts');

        // Ordered by code: the inactive cash bridge (1000) comes first.
        $cash = $response->json('data.accounts.0');
        $this->assertSame([
            'id', 'account_id', 'code', 'alias', 'is_active', 'notes',
            'account', 'balances', 'created_at', 'updated_at',
        ], array_keys($cash));
        $this->assertSame('1000', $cash['code']);
        $this->assertSame('Cash', $cash['alias']);
        $this->assertFalse($cash['is_active']);
        $this->assertSame('Petty cash', $cash['notes']);
        $this->assertSame($this->cashAccountId, $cash['account_id']);
        $this->assertSame('Cash Account', $cash['account']['name']);
        $this->assertTrue($cash['account']['is_active']);
        $this->assertSame('D', $cash['account']['default_balance_type']);
        $this->assertSame(['id', 'name', 'group_nature', 'normal_balance_type'], array_keys($cash['account']['account_group']));
        $this->assertSame('Current Assets', $cash['account']['account_group']['name']);
        $this->assertSame('asset', $cash['account']['account_group']['group_nature']);
        $this->assertSame([], $cash['balances']);

        // Bank bridge (2000) carries the fiscal-year balance, in major units.
        $bank = $response->json('data.accounts.1');
        $this->assertSame('2000', $bank['code']);
        $this->assertTrue($bank['is_active']);
        $this->assertCount(1, $bank['balances']);
        $this->assertSame([
            'id', 'fiscal_year_id', 'branch_id', 'opening_balance', 'opening_balance_type',
            'previous_year_balance', 'previous_year_balance_type',
        ], array_keys($bank['balances'][0]));
        $this->assertEqualsWithDelta(1234.56, $bank['balances'][0]['opening_balance'], 0.0001);
        $this->assertSame('D', $bank['balances'][0]['opening_balance_type']);
        $this->assertEqualsWithDelta(6543.21, $bank['balances'][0]['previous_year_balance'], 0.0001);
        $this->assertSame('C', $bank['balances'][0]['previous_year_balance_type']);
    }

    public function test_accounts_returns_empty_list_when_company_database_is_missing(): void
    {
        $this->mockCompanyDatabase(exists: false);

        $this->actingAsManagementUser()
            ->getJson('/api/tenant/companies/'.$this->company->id.'/accounts')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.company_id', (int) $this->company->id)
            ->assertJsonPath('data.database.exists', false)
            ->assertJsonPath('data.accounts', []);
    }

    public function test_account_transactions_fan_out_rows_for_bridged_account(): void
    {
        $this->mockCompanyDatabase(exists: true);

        $bridgeId = $this->withinTenant(function (): int {
            $this->company->forceFill(['is_active' => true])->save();

            $db = DB::connection('company');

            $bridgeId = (int) $db->table('company_accounts')
                ->where('account_id', $this->bankAccountId)
                ->value('id');

            $voucherTypeId = (int) $db->table('voucher_types')->insertGetId([
                'name' => 'Journal',
                'code' => 'JRN',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $voucherId = (int) $db->table('vouchers')->insertGetId([
                'voucher_type_id' => $voucherTypeId,
                'number' => 'V-1',
                'date' => '2026-01-15',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $db->table('voucher_details')->insert([
                [
                    'voucher_id' => $voucherId,
                    'company_account_id' => $bridgeId,
                    'type' => 'D',
                    'amount' => 12345,
                    'narration' => 'Opening',
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);

            return $bridgeId;
        });

        $response = $this->actingAsManagementUser()
            ->getJson('/api/tenant/accounts/'.$this->bankAccountId.'/transactions');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.account_id', $this->bankAccountId)
            ->assertJsonCount(1, 'data.companies')
            ->assertJsonPath('data.companies.0.has_bridge', true)
            ->assertJsonPath('data.companies.0.company_account_id', $bridgeId)
            ->assertJsonCount(1, 'data.companies.0.rows')
            ->assertJsonPath('data.warnings', []);

        $row = $response->json('data.companies.0.rows.0');

        $this->assertSame('V-1', $row['number']);
        $this->assertSame('2026-01-15', $row['date']);
        $this->assertSame('Opening', $row['narration']);
        $this->assertEqualsWithDelta(123.45, $row['debit'], 0.0001);
        $this->assertEqualsWithDelta(0.0, $row['credit'], 0.0001);
        // The bridge carries a 1234.56 opening balance (seeded), so the running
        // balance is opening + this debit.
        $this->assertEqualsWithDelta(1234.56, $response->json('data.companies.0.opening.debit'), 0.0001);
        $this->assertEqualsWithDelta(1358.01, $row['balance'], 0.0001);
    }

    /**
     * Replace the manager with one whose MySQL-only existence probe answers the
     * given value and whose connection switch points at the sqlite company DB.
     */
    private function mockCompanyDatabase(bool $exists): void
    {
        $dbPath = $this->companyDatabasePath((int) $this->company->id);

        $this->mock(CompanyDatabaseManager::class, function (MockInterface $mock) use ($exists, $dbPath): void {
            $mock->shouldReceive('exists')->andReturn($exists);
            $mock->shouldReceive('setCompanyConnection')->andReturnUsing(function () use ($dbPath): void {
                config([
                    'database.connections.company' => [
                        'driver' => 'sqlite',
                        'database' => $dbPath,
                        'prefix' => '',
                        'foreign_key_constraints' => true,
                    ],
                ]);

                DB::purge('company');
            });
        });
    }

    private function companyDatabasePath(int $companyId): string
    {
        return database_path(self::TENANT_DB_PREFIX.'test_c'.$companyId);
    }

    /**
     * Build the sqlite company database from the company-tier migration set
     * (excluding the MySQL-only core triggers, which are driver-guarded, and
     * mirroring the provisioning path used by the purchase API tests).
     */
    private function provisionCompanyDatabase(int $companyId): void
    {
        $dbPath = $this->companyDatabasePath($companyId);

        if (is_file($dbPath)) {
            @unlink($dbPath);
        }

        touch($dbPath);

        config([
            'database.connections.company' => [
                'driver' => 'sqlite',
                'database' => $dbPath,
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);

        DB::purge('company');

        $paths = [
            database_path('migrations/tenant/00_foundation'),
            database_path('migrations/tenant/01_company'),
            base_path('packages/modules/masters/database/migrations/company'),
            base_path('packages/modules/tax/database/migrations/company'),
            base_path('packages/modules/accounting/database/migrations/company'),
            base_path('packages/modules/billing/database/migrations/company'),
            base_path('packages/modules/parties/database/migrations/company'),
            base_path('packages/modules/inventory/database/migrations/company'),
            base_path('packages/modules/purchase/database/migrations/company'),
            database_path('migrations/tenant/13_nepal'),
        ];

        Artisan::call('migrate', [
            '--database' => 'company',
            '--path' => $paths,
            '--force' => true,
            '--realpath' => true,
        ]);

        DB::purge('company');
    }

    /**
     * Tenant-shared chart of accounts: one asset group with a cash and a bank
     * ledger, so the bridge rows have a real account + group to resolve.
     */
    private function seedChartOfAccounts(): void
    {
        $this->withinTenant(function (): void {
            $group = AccountGroup::create([
                'name' => 'Current Assets',
                'code' => 'CA',
                'group_nature' => 'asset',
                'normal_balance_type' => 'D',
            ]);

            $this->cashAccountId = (int) Account::create([
                'name' => 'Cash Account',
                'code' => 'CASH',
                'account_group_id' => $group->id,
                'is_active' => true,
                'default_balance_type' => 'D',
            ])->id;

            $this->bankAccountId = (int) Account::create([
                'name' => 'Bank Account',
                'code' => 'BANK',
                'account_group_id' => $group->id,
                'is_active' => true,
                'default_balance_type' => 'D',
            ])->id;
        });
    }

    /**
     * Company-side bridge rows plus a fiscal-year balance on the bank ledger.
     */
    private function seedCompanyAccounts(): void
    {
        $company = DB::connection('company');
        $now = now();

        $fiscalYearId = (int) $company->table('fiscal_years')->insertGetId([
            'rank' => 1,
            'name' => 'FY 2082/83',
            'code' => 'FY2082',
            'start_date' => '2025-07-17',
            'end_date' => '2026-07-16',
            'is_current' => true,
            'allow_entry' => true,
            'is_active' => true,
            'is_closed' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $company->table('company_accounts')->insert([
            [
                'account_id' => $this->cashAccountId,
                'code' => '1000',
                'alias' => 'Cash',
                'is_active' => false,
                'notes' => 'Petty cash',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        $bankBridgeId = (int) $company->table('company_accounts')->insertGetId([
            'account_id' => $this->bankAccountId,
            'code' => '2000',
            'alias' => 'Bank',
            'is_active' => true,
            'notes' => 'Primary bank',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $company->table('account_balances')->insert([
            'company_account_id' => $bankBridgeId,
            'fiscal_year_id' => $fiscalYearId,
            'branch_id' => null,
            'opening_balance' => 123456,
            'opening_balance_type' => 'D',
            'previous_year_balance' => 654321,
            'previous_year_balance_type' => 'C',
            'is_closed' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
