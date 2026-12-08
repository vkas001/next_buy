<?php

declare(strict_types=1);

namespace Tests\Feature;

use Ibiz\Modules\Accounting\Http\Controllers\VoucherController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TenantTestCase;

/**
 * Company-tier voucher (journal) surface: list/show routes + balanced manual
 * entry through the posting kernel (unbalanced rejected).
 */
class VoucherApiTest extends TenantTestCase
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

    public function test_voucher_routes_are_registered(): void
    {
        foreach (['vouchers.index', 'vouchers.show', 'vouchers.store'] as $name) {
            $this->assertTrue(Route::has($name), "Missing route [{$name}].");
        }
    }

    public function test_store_posts_a_balanced_voucher_and_rejects_unbalanced(): void
    {
        $this->withinCompany(function (): void {
            $db = DB::connection('company');

            $typeId = (int) $db->table('voucher_types')->insertGetId([
                'code' => 'JV',
                'name' => 'Journal Voucher',
                'affects_inventory' => 'no',
                'affects_accounting' => 'yes',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $debit = (int) $db->table('company_accounts')->insertGetId([
                'account_id' => 1, 'code' => 'CASH', 'alias' => 'Cash', 'is_active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $credit = (int) $db->table('company_accounts')->insertGetId([
                'account_id' => 2, 'code' => 'SALES', 'alias' => 'Sales', 'is_active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);

            $controller = app(VoucherController::class);

            $ok = $controller->store(Request::create('/api/company/accounting/vouchers', 'POST', [
                'voucher_type_id' => $typeId,
                'entries' => [
                    ['account_id' => $debit, 'type' => 'D', 'amount' => 1000],
                    ['account_id' => $credit, 'type' => 'C', 'amount' => 1000],
                ],
            ]));
            $this->assertSame(201, $ok->getStatusCode());

            $bad = $controller->store(Request::create('/api/company/accounting/vouchers', 'POST', [
                'voucher_type_id' => $typeId,
                'entries' => [
                    ['account_id' => $debit, 'type' => 'D', 'amount' => 1000],
                    ['account_id' => $credit, 'type' => 'C', 'amount' => 900],
                ],
            ]));
            $this->assertSame(422, $bad->getStatusCode());

            $this->assertSame(1, $db->table('vouchers')->count());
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
