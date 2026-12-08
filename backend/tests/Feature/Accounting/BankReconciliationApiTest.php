<?php

declare(strict_types=1);

namespace Tests\Feature\Accounting;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * Company-tier bank reconciliation API (workstream S9): create/import statement
 * lines, auto/manual match against the cash/bank ledger, unmatch, and the
 * reconciliation statement (book vs statement balance + outstanding items).
 */
class BankReconciliationApiTest extends BankReconciliationTenantTestCase
{
    use InteractsWithAccountingCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installAccountingModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);
        $this->seedAccountingFixtures();
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_routes_are_registered_and_tables_exist(): void
    {
        $expected = [
            'bank-reconciliations.index',
            'bank-reconciliations.store',
            'bank-reconciliations.show',
            'bank-reconciliations.statement',
            'bank-reconciliations.import',
            'bank-reconciliations.auto-match',
            'bank-reconciliations.lines.match',
            'bank-reconciliations.lines.unmatch',
            'bank-reconciliations.complete',
        ];

        foreach ($expected as $name) {
            $this->assertTrue(Route::has($name), "Expected route [{$name}] to be registered.");
        }

        $store = Route::getRoutes()->getByName('bank-reconciliations.store');
        $this->assertNotNull($store);
        $this->assertSame('api/company/accounting/bank-reconciliations', $store->uri());
        $this->assertContains('module.enabled:accounting', $store->gatherMiddleware());
        $this->assertContains('ensure.token.tenant.matches', $store->gatherMiddleware());
        $this->assertContains('permission:bank_reconciliation:create', $store->gatherMiddleware());

        $connection = Schema::connection('company');
        foreach (['bank_reconciliations', 'bank_reconciliation_lines'] as $table) {
            $this->assertTrue($connection->hasTable($table), "Expected table [{$table}] to exist.");
        }
    }

    public function test_creates_reconciliation_with_inline_statement_lines(): void
    {
        $response = $this->authCompany()->postJson('/api/company/accounting/bank-reconciliations', [
            'company_account_id' => $this->fixtures['bank_account'],
            'statement_start_date' => '2026-01-01',
            'statement_end_date' => '2026-01-31',
            'opening_balance' => 100000,
            'closing_balance' => 103000,
            'lines' => [
                ['date' => '2026-01-05', 'description' => 'Deposit', 'amount_minor' => 5000],
                ['date' => '2026-01-06', 'description' => 'Withdrawal', 'amount_minor' => -2000],
            ],
        ]);

        $response->assertCreated();
        $response->assertJsonPath('data.status', 'draft');
        $response->assertJsonPath('data.opening_balance', 100000);
        $response->assertJsonCount(2, 'data.lines');
        $response->assertJsonPath('data.lines.0.amount_minor', 5000);
    }

    public function test_imports_json_statement_lines(): void
    {
        $id = $this->createReconciliation();

        $response = $this->authCompany()->postJson("/api/company/accounting/bank-reconciliations/{$id}/import", [
            'lines' => [
                ['date' => '2026-01-07', 'description' => 'Cheque', 'reference' => 'CHQ-1', 'amount_minor' => 7500],
                ['date' => '2026-01-08', 'description' => 'Fee', 'amount' => '-12.50'],
            ],
        ]);

        $response->assertCreated();
        $response->assertJsonPath('imported', 2);
        $response->assertJsonCount(2, 'data.lines');
        $response->assertJsonPath('data.lines.1.amount_minor', -1250);
    }

    public function test_imports_csv_statement_lines(): void
    {
        $id = $this->createReconciliation();

        $csv = "date,description,reference,amount\n"
            ."2026-01-09,Deposit,DEP-9,120.00\n"
            ."2026-01-10,Bank charge,,5.25\n";

        $response = $this->authCompany()->post(
            "/api/company/accounting/bank-reconciliations/{$id}/import",
            ['file' => UploadedFile::fake()->createWithContent('statement.csv', $csv)],
        );

        $response->assertCreated();
        $response->assertJsonPath('imported', 2);

        $lines = DB::connection('company')->table('bank_reconciliation_lines')
            ->where('bank_reconciliation_id', $id)
            ->orderBy('id')
            ->get();

        $this->assertSame(12000, (int) $lines[0]->amount_minor);
        $this->assertSame(525, (int) $lines[1]->amount_minor);
    }

    public function test_auto_match_matches_statement_lines_to_the_ledger(): void
    {
        $bank = $this->fixtures['bank_account'];
        $this->createLedgerLine($bank, 'D', 5000, '2026-01-05', 'V-1');
        $this->createLedgerLine($bank, 'C', 2000, '2026-01-06', 'V-2');

        $id = $this->createReconciliation([
            ['date' => '2026-01-05', 'amount_minor' => 5000],
            ['date' => '2026-01-06', 'amount_minor' => -2000],
        ]);

        $response = $this->authCompany()->postJson("/api/company/accounting/bank-reconciliations/{$id}/auto-match");

        $response->assertOk();
        $response->assertJsonPath('matched', 2);
        $response->assertJsonPath('data.status', 'in_progress');
        $response->assertJsonPath('data.lines.0.is_matched', true);
        $response->assertJsonPath('data.lines.0.match_type', 'auto');
        $response->assertJsonPath('data.lines.1.is_matched', true);
    }

    public function test_manual_match_and_unmatch(): void
    {
        $bank = $this->fixtures['bank_account'];
        $detailId = $this->createLedgerLine($bank, 'D', 5000, '2026-01-05', 'V-1');

        $id = $this->createReconciliation([['date' => '2026-01-05', 'amount_minor' => 5000]]);
        $lineId = (int) DB::connection('company')->table('bank_reconciliation_lines')
            ->where('bank_reconciliation_id', $id)->value('id');

        $this->authCompany()
            ->postJson("/api/company/accounting/bank-reconciliations/{$id}/lines/{$lineId}/match", [
                'voucher_detail_id' => $detailId,
            ])
            ->assertOk()
            ->assertJsonPath('data.is_matched', true)
            ->assertJsonPath('data.match_type', 'manual');

        $this->authCompany()
            ->postJson("/api/company/accounting/bank-reconciliations/{$id}/lines/{$lineId}/unmatch")
            ->assertOk()
            ->assertJsonPath('data.is_matched', false)
            ->assertJsonPath('data.voucher_detail_id', null);
    }

    public function test_manual_match_rejects_an_amount_mismatch(): void
    {
        $bank = $this->fixtures['bank_account'];
        $detailId = $this->createLedgerLine($bank, 'D', 5000, '2026-01-05', 'V-1');

        $id = $this->createReconciliation([['date' => '2026-01-06', 'amount_minor' => -2000]]);
        $lineId = (int) DB::connection('company')->table('bank_reconciliation_lines')
            ->where('bank_reconciliation_id', $id)->value('id');

        $this->authCompany()
            ->postJson("/api/company/accounting/bank-reconciliations/{$id}/lines/{$lineId}/match", [
                'voucher_detail_id' => $detailId,
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_statement_reports_book_vs_statement_and_outstanding_items(): void
    {
        $bank = $this->fixtures['bank_account'];
        $this->createLedgerLine($bank, 'D', 5000, '2026-01-05', 'V-1');
        $this->createLedgerLine($bank, 'C', 2000, '2026-01-06', 'V-2');
        $this->createLedgerLine($bank, 'D', 700, '2026-01-20', 'V-3');

        $id = $this->createReconciliation(
            [
                ['date' => '2026-01-05', 'amount_minor' => 5000],
                ['date' => '2026-01-06', 'amount_minor' => -2000],
                ['date' => '2026-01-15', 'amount_minor' => 1000],
            ],
            closingBalance: 4000,
        );

        $this->authCompany()->postJson("/api/company/accounting/bank-reconciliations/{$id}/auto-match")
            ->assertOk()
            ->assertJsonPath('matched', 2);

        $response = $this->authCompany()->getJson("/api/company/accounting/bank-reconciliations/{$id}/statement");

        $response->assertOk();
        $response->assertJsonPath('data.book_movement', 3700);
        $response->assertJsonPath('data.book_balance', 3700);
        $response->assertJsonPath('data.statement_balance', 4000);
        $response->assertJsonPath('data.difference', -300);
        $response->assertJsonPath('data.matched_lines', 2);
        $response->assertJsonPath('data.total_lines', 3);
        $response->assertJsonCount(1, 'data.unmatched_statement_lines');
        $response->assertJsonPath('data.unmatched_statement_lines.0.amount_minor', 1000);
        $response->assertJsonCount(1, 'data.unmatched_book_lines');
        $response->assertJsonPath('data.unmatched_book_lines.0.amount_minor', 700);
        $response->assertJsonPath('data.is_reconciled', false);
    }

    public function test_permission_gating_denies_a_user_without_the_permission(): void
    {
        [$user, $token] = $this->createUserWithoutBankPermission();

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->withHeader('X-Tenant-ID', $this->tenant->id)
            ->withToken($token)
            ->withHeader('X-Company-ID', (string) $this->company->id)
            ->getJson('/api/company/accounting/bank-reconciliations')
            ->assertForbidden();
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     */
    private function createReconciliation(array $lines = [], int $closingBalance = 0): int
    {
        $response = $this->authCompany()->postJson('/api/company/accounting/bank-reconciliations', [
            'company_account_id' => $this->fixtures['bank_account'],
            'statement_start_date' => '2026-01-01',
            'statement_end_date' => '2026-01-31',
            'opening_balance' => 0,
            'closing_balance' => $closingBalance,
            'lines' => $lines,
        ]);

        $response->assertCreated();

        return (int) $response->json('data.id');
    }

    /**
     * @return array{0: User, 1: string}
     */
    private function createUserWithoutBankPermission(): array
    {
        return $this->withinTenant(function (): array {
            $user = User::factory()->create([
                'name' => 'Limited User',
                'username' => 'limited',
                'email' => 'limited@example.com',
                'is_active' => true,
            ]);

            $user->companyAssignments()->create([
                'company_id' => $this->company->id,
                'role_id' => $this->managerRole->id,
            ]);

            $token = $user->createToken('auth_token');
            $token->token->forceFill(['tenant_id' => $this->tenant->id])->save();

            return [$user, $token->accessToken];
        });
    }
}
