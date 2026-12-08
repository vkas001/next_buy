<?php

declare(strict_types=1);

namespace Tests\Feature\Sales;

use App\Models\Company;
use App\Models\Tenant;
use App\Services\Tenancy\CompanyDatabaseManager;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The sales tamper trigger, exercised against a REAL MySQL company database.
 *
 * The SQLite suites deliberately skip the MySQL-only tamper triggers, so
 * `SalesPostingApiTest` proves the cancel *service* works while saying nothing
 * about the trigger sitting in front of it. That gap let
 * `trg_sales_documents_prevent_update` blanket-block every status change on a
 * posted document, which made `POST /sales-documents/{id}/cancel` fail with
 * "Core fields of a posted document cannot be modified."
 *
 * The contract this pins down:
 *   - posted -> cancelled is ALLOWED (SalesPostingService::cancel flips it
 *     after posting the reversal voucher);
 *   - posted -> draft (or any other status) is BLOCKED;
 *   - changing total_amount or document_number on a posted document is BLOCKED;
 *   - deleting any sales document is BLOCKED;
 *   - non-core edits on a posted document still go through.
 *
 * @group mysql  - real-MySQL provisioning conflicts with the shared sqlite
 *                 RefreshDatabase state; run with `php artisan test --group=mysql`.
 */
class SalesTamperTriggerMySqlTest extends TestCase
{
    use RefreshDatabase;

    private const SERVER_CONN = 'mysql_server_sales_tamper';

    private const TENANT_ID = 'tamper_tenant';

    private const TENANT_DB = 'ibiz_tamper_tenant';

    private const COMPANY_ID = 1;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('database.connections.'.self::SERVER_CONN, $this->serverConfig());
        Config::set('tenancy.database.template_tenant_connection', self::SERVER_CONN);
        DB::purge(self::SERVER_CONN);

        $server = DB::connection(self::SERVER_CONN);
        $server->statement('DROP DATABASE IF EXISTS `'.self::TENANT_DB.'`');
        $server->statement('DROP DATABASE IF EXISTS `'.self::TENANT_DB.'_c'.self::COMPANY_ID.'`');

        $this->tenant = Tenant::create([
            'id' => self::TENANT_ID,
            'name' => 'Tamper Test Tenant',
            'is_active' => true,
        ]);

        tenancy()->initialize($this->tenant);
        try {
            Artisan::call('migrate', config('tenancy.migration_parameters'));
            Company::create([
                'name' => 'Tamper Co',
                'date_type' => 'AD',
                'is_active' => true,
            ]);
            app(CompanyDatabaseManager::class)->provision(self::COMPANY_ID, self::TENANT_ID, 'Tamper Co');
        } finally {
            tenancy()->end();
        }

        $this->beforeApplicationDestroyed(function () {
            try {
                tenancy()->end();
            } catch (\Throwable) {
            }
            try {
                $server = DB::connection(self::SERVER_CONN);
                $server->statement('DROP DATABASE IF EXISTS `'.self::TENANT_DB.'`');
                $server->statement('DROP DATABASE IF EXISTS `'.self::TENANT_DB.'_c'.self::COMPANY_ID.'`');
            } catch (\Throwable) {
            }
        });
    }

    protected function tearDown(): void
    {
        Config::set('tenancy.database.template_tenant_connection', null);
        unset(config('database.connections')[self::SERVER_CONN]);

        parent::tearDown();
    }

    public function test_the_trigger_exists_on_the_company_database(): void
    {
        $this->assertTrue($this->triggerExists('trg_sales_documents_prevent_update'));
        $this->assertTrue($this->triggerExists('trg_sales_documents_prevent_delete'));
    }

    public function test_a_posted_document_can_be_cancelled(): void
    {
        $id = $this->insertDocument(status: 'posted');

        $this->assertSame('cancelled', $this->updateStatus($id, 'cancelled'));
    }

    public function test_a_posted_document_cannot_be_reverted_to_draft(): void
    {
        $id = $this->insertDocument(status: 'posted');

        $this->assertTriggerBlocked(fn () => $this->updateStatus($id, 'draft'));
    }

    public function test_a_posted_documents_total_cannot_be_changed(): void
    {
        $id = $this->insertDocument(status: 'posted');

        $this->assertTriggerBlocked(function () use ($id) {
            DB::connection('company')->table('sales_documents')
                ->where('id', $id)
                ->update(['total_amount' => 999999]);
        });
    }

    public function test_a_posted_documents_number_cannot_be_changed(): void
    {
        $id = $this->insertDocument(status: 'posted');

        $this->assertTriggerBlocked(function () use ($id) {
            DB::connection('company')->table('sales_documents')
                ->where('id', $id)
                ->update(['document_number' => 'TAMPERED-0001']);
        });
    }

    public function test_a_posted_document_still_accepts_non_core_edits(): void
    {
        $id = $this->insertDocument(status: 'posted');

        $affected = DB::connection('company')->table('sales_documents')
            ->where('id', $id)
            ->update(['notes' => 'Checked by the auditor']);

        $this->assertSame(1, $affected);
        $this->assertSame(
            'Checked by the auditor',
            DB::connection('company')->table('sales_documents')->where('id', $id)->value('notes'),
        );
    }

    public function test_a_draft_document_is_not_restricted_at_all(): void
    {
        $id = $this->insertDocument(status: 'draft');

        // Editing the core financial fields is unrestricted while still a draft.
        $this->assertSame(
            1,
            DB::connection('company')->table('sales_documents')
                ->where('id', $id)
                ->update(['total_amount' => 12345, 'document_number' => 'TAMPERED-0002']),
        );

        $this->assertSame('posted', $this->updateStatus($id, 'posted'));
    }

    public function test_a_sales_document_cannot_be_deleted(): void
    {
        $id = $this->insertDocument(status: 'draft');

        $this->assertTriggerBlocked(function () use ($id) {
            DB::connection('company')->table('sales_documents')->where('id', $id)->delete();
        });
    }

    /**
     * Insert a minimal sales document with the status the trigger keys off.
     */
    private function insertDocument(string $status): int
    {
        return (int) DB::connection('company')->table('sales_documents')->insertGetId([
            'document_number' => 'TRG-'.strtoupper($status).'-'.uniqid(),
            'document_status' => $status,
            'document_date' => now()->toDateString(),
            'subtotal' => 10000,
            'total_amount' => 10000,
            'created_by_user_id' => 1,
        ]);
    }

    private function updateStatus(int $id, string $status): string
    {
        DB::connection('company')->table('sales_documents')
            ->where('id', $id)
            ->update(['document_status' => $status]);

        return (string) DB::connection('company')->table('sales_documents')->where('id', $id)->value('document_status');
    }

    /**
     * The triggers raise SQLSTATE 45000 (an uncaught user-defined SIGNAL), so
     * the query surfaces as a QueryException rather than a Laravel HTTP error.
     */
    private function assertTriggerBlocked(callable $mutation): void
    {
        try {
            $mutation();
        } catch (QueryException $e) {
            $this->assertStringContainsString('45000', $e->getMessage());

            return;
        }

        $this->fail('Expected the tamper trigger to block this mutation, but it succeeded.');
    }

    private function triggerExists(string $name): bool
    {
        return (bool) DB::connection('company')->selectOne(
            'SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME = ?',
            [$name],
        );
    }

    private function serverConfig(): array
    {
        return [
            'driver' => 'mysql',
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => null,
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
        ];
    }
}
