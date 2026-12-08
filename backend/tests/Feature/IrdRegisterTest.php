<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Tenant\Cbms\CbmsLog;
use App\Models\Tenant\Ird\IrdBill;
use App\Services\Ird\IrdBillService;
use Ibiz\Modules\Sales\Models\SalesDocument;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

/**
 * IRD register (Nepal e-billing): materialization from posted sales documents,
 * idempotency, immutability, and the CBMS sync-status overlay.
 */
class IrdRegisterTest extends TenantTestCase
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

    public function test_refresh_materializes_posted_bills_idempotently_and_overlays_sync_status(): void
    {
        $documentId = $this->seedPostedSale('INV-1', 100000, 13000);

        $this->assertSame(1, $this->withinCompany(fn (): int => app(IrdBillService::class)->refresh()));

        // Idempotent — the fiscal snapshot is never rewritten.
        $this->assertSame(0, $this->withinCompany(fn (): int => app(IrdBillService::class)->refresh()));

        $bill = $this->withinCompany(fn (): ?IrdBill => IrdBill::query()->find($documentId));
        $this->assertNotNull($bill);
        $this->assertSame('INV-1', $bill->bill_no);
        $this->assertSame(100000, (int) $bill->taxable_amount);
        $this->assertSame(13000, (int) $bill->tax_amount);
        $this->assertSame(113000, (int) $bill->total_amount);
        $this->assertTrue($bill->is_bill_active);

        // No CBMS log yet → not_synced.
        $this->assertSame(
            'not_synced',
            $this->withinCompany(fn (): string => app(IrdBillService::class)->syncStatus($bill)),
        );

        // A synced CBMS log overrides the overlay.
        $this->withinCompany(function () use ($documentId): void {
            CbmsLog::query()->create([
                'document_type' => SalesDocument::class,
                'document_id' => $documentId,
                'action' => 'bill',
                'status' => 'synced',
            ]);
        });

        $this->assertSame(
            'synced',
            $this->withinCompany(fn (): string => app(IrdBillService::class)->syncStatus($bill->fresh())),
        );
    }

    public function test_cancelled_documents_are_materialized_inactive(): void
    {
        $documentId = $this->seedPostedSale('INV-2', 50000, 0, 'cancelled');

        $this->withinCompany(fn (): int => app(IrdBillService::class)->refresh());

        $bill = $this->withinCompany(fn (): ?IrdBill => IrdBill::query()->find($documentId));
        $this->assertNotNull($bill);
        $this->assertFalse($bill->is_bill_active);
    }

    private function seedPostedSale(string $number, int $subtotal, int $tax, string $status = 'posted'): int
    {
        return $this->withinCompany(function () use ($number, $subtotal, $tax, $status): int {
            $db = DB::connection('company');

            $userId = (int) $db->table('users')->insertGetId([
                'name' => 'Cashier',
                'username' => 'cashier',
                'email' => 'cashier@example.test',
                'password' => bcrypt('secret'),
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return (int) $db->table('sales_documents')->insertGetId([
                'document_number' => $number,
                'document_date' => '2026-01-15',
                'document_status' => $status,
                'subtotal' => $subtotal,
                'discount_amount' => 0,
                'tax_amount' => $tax,
                'total_amount' => $subtotal + $tax,
                'created_by_user_id' => $userId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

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
                database_path('migrations/tenant/12_promotion'),
                database_path('migrations/tenant/14_terminal'),
                base_path('packages/modules/masters/database/migrations/company'),
                base_path('packages/modules/accounting/database/migrations/company'),
                base_path('packages/modules/tax/database/migrations/company'),
                base_path('packages/modules/sales/database/migrations/company'),
                database_path('migrations/tenant/17_cbms'),
                database_path('migrations/tenant/18_ird'),
            ],
            '--force' => true,
            '--realpath' => true,
        ]);
        DB::purge('company');
    }
}
