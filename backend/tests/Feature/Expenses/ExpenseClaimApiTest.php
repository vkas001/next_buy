<?php

declare(strict_types=1);

namespace Tests\Feature\Expenses;

use Ibiz\Modules\Expenses\Models\ExpClaim;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ExpenseClaimApiTest extends ExpensesTenantTestCase
{
    use InteractsWithExpensesCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installExpensesModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase((int) $this->company->id);
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_creates_a_draft_claim_with_a_server_computed_total(): void
    {
        $response = $this->authCompany()
            ->postJson('/api/company/expenses/claims', [
                'employee_id' => 7,
                'category' => 'travel',
                'lines' => [
                    ['description' => 'Taxi', 'amount_minor' => 12000],
                    ['description' => 'Hotel', 'amount_minor' => 8000, 'expense_date' => '2026-10-01'],
                ],
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.status', ExpClaim::STATUS_DRAFT)
            ->assertJsonPath('data.amount_minor', 20000)
            ->assertJsonPath('data.employee_id', 7)
            ->assertJsonCount(2, 'data.lines');

        $this->assertNotEmpty($response->json('data.claim_no'));
    }

    public function test_requires_at_least_one_line(): void
    {
        $this->authCompany()
            ->postJson('/api/company/expenses/claims', ['lines' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors('lines');
    }

    public function test_approval_posts_the_expense_and_payable_voucher(): void
    {
        $claim = $this->createSubmittedClaim(20000);

        $response = $this->authCompany()
            ->postJson("/api/company/expenses/claims/{$claim['id']}/approve")
            ->assertStatus(200)
            ->assertJsonPath('data.status', ExpClaim::STATUS_APPROVED);

        $voucherId = $response->json('data.voucher_id');
        $this->assertNotNull($voucherId, 'Approval must post a ledger voucher.');

        $this->onCompany((int) $this->company->id, function () use ($claim, $voucherId): void {
            $this->assertDatabaseHas('vouchers', ['id' => (int) $voucherId], 'company');
            $this->assertDatabaseHas('exp_claims', ['id' => $claim['id'], 'voucher_id' => (int) $voucherId], 'company');

            $lines = $this->voucherLines((int) $voucherId);
            $this->assertTrue(
                $lines->contains(fn ($d): bool => (int) $d->company_account_id === $this->accountId('PURCHASE') && $d->type === 'D' && (int) $d->amount === 20000),
                'Missing expense debit line.'
            );
            $this->assertTrue(
                $lines->contains(fn ($d): bool => (int) $d->company_account_id === $this->accountId('SUNDRY_CREDITORS') && $d->type === 'C' && (int) $d->amount === 20000),
                'Missing reimbursement payable credit line.'
            );
        });
    }

    public function test_payout_posts_the_payable_to_cash_voucher(): void
    {
        $claim = $this->createSubmittedClaim(20000);

        $this->authCompany()
            ->postJson("/api/company/expenses/claims/{$claim['id']}/approve")
            ->assertStatus(200);

        $response = $this->authCompany()
            ->postJson("/api/company/expenses/claims/{$claim['id']}/pay")
            ->assertStatus(200)
            ->assertJsonPath('data.status', ExpClaim::STATUS_PAID);

        $payoutVoucherId = $response->json('data.payout_voucher_id');
        $this->assertNotNull($payoutVoucherId, 'Payout must post a ledger voucher.');

        $this->onCompany((int) $this->company->id, function () use ($payoutVoucherId): void {
            $lines = $this->voucherLines((int) $payoutVoucherId);
            $this->assertTrue(
                $lines->contains(fn ($d): bool => (int) $d->company_account_id === $this->accountId('SUNDRY_CREDITORS') && $d->type === 'D'),
                'Missing payable settlement debit line.'
            );
            $this->assertTrue(
                $lines->contains(fn ($d): bool => (int) $d->company_account_id === $this->accountId('CASH') && $d->type === 'C'),
                'Missing cash credit line.'
            );
        });
    }

    public function test_rejects_a_submitted_claim_with_a_reason(): void
    {
        $claim = $this->createSubmittedClaim(5000);

        $this->authCompany()
            ->postJson("/api/company/expenses/claims/{$claim['id']}/reject", ['reason' => 'Missing receipts'])
            ->assertStatus(200)
            ->assertJsonPath('data.status', ExpClaim::STATUS_REJECTED)
            ->assertJsonPath('data.rejection_reason', 'Missing receipts');
    }

    public function test_reject_requires_a_reason(): void
    {
        $claim = $this->createSubmittedClaim(5000);

        $this->authCompany()
            ->postJson("/api/company/expenses/claims/{$claim['id']}/reject", [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('reason');
    }

    public function test_cannot_approve_a_draft_claim(): void
    {
        $claim = $this->createDraftClaim(5000);

        $this->authCompany()
            ->postJson("/api/company/expenses/claims/{$claim['id']}/approve")
            ->assertStatus(422)
            ->assertJsonValidationErrors('status');
    }

    public function test_cannot_pay_before_approval(): void
    {
        $claim = $this->createSubmittedClaim(5000);

        $this->authCompany()
            ->postJson("/api/company/expenses/claims/{$claim['id']}/pay")
            ->assertStatus(422)
            ->assertJsonValidationErrors('status');
    }

    /**
     * @return array<string, mixed>
     */
    private function createDraftClaim(int $amountMinor): array
    {
        return $this->authCompany()
            ->postJson('/api/company/expenses/claims', [
                'employee_id' => 7,
                'category' => 'travel',
                'lines' => [
                    ['description' => 'Expense', 'amount_minor' => $amountMinor],
                ],
            ])
            ->assertStatus(201)
            ->json('data');
    }

    /**
     * @return array<string, mixed>
     */
    private function createSubmittedClaim(int $amountMinor): array
    {
        $claim = $this->createDraftClaim($amountMinor);

        $this->authCompany()
            ->postJson("/api/company/expenses/claims/{$claim['id']}/submit")
            ->assertStatus(200)
            ->assertJsonPath('data.status', ExpClaim::STATUS_SUBMITTED);

        return $claim;
    }

    private function accountId(string $code): int
    {
        return (int) DB::connection('company')->table('company_accounts')->where('code', $code)->value('id');
    }

    /**
     * @return Collection<int, object>
     */
    private function voucherLines(int $voucherId): Collection
    {
        return DB::connection('company')->table('voucher_details')->where('voucher_id', $voucherId)->get();
    }
}
