<?php

declare(strict_types=1);

namespace Tests\Feature\School;

use Ibiz\Modules\Masters\Database\Seeders\NumberingTypeSeeder;
use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

/**
 * School fees: heads + structures, invoice generation (snapshotted total),
 * receipts keeping paid/status in sync, overpayment rejection and cancel.
 */
class SchoolFeeApiTest extends TenantTestCase
{
    use InteractsWithSchoolCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installSchoolModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);
        $this->grantSchoolPermissionsToManagementUser();

        $this->withinCompany(fn () => (new NumberingTypeSeeder)->run());
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_fee_head_and_structure_with_lines(): void
    {
        $tuition = $this->createHead('TUITION', 'Tuition');
        $transport = $this->createHead('TRANSPORT', 'Transport');

        $structure = $this->authCompany()->postJson('/api/company/school/fee-structures', [
            'name' => 'Grade 1 Monthly',
            'lines' => [
                ['fee_head_id' => $tuition, 'amount_minor' => 500000],
                ['fee_head_id' => $transport, 'amount_minor' => 100000],
            ],
        ]);

        $structure->assertCreated();
        $this->assertSame(600000, $structure->json('data.total_minor'));

        $this->authCompany()->getJson('/api/company/school/fee-structures')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Grade 1 Monthly']);
    }

    public function test_invoice_generation_snapshots_the_structure_total(): void
    {
        $structureId = $this->seedStructure(600000);
        $studentId = $this->createStudent('ADM-1');

        $invoice = $this->authCompany()->postJson('/api/company/school/fee-invoices', [
            'student_id' => $studentId,
            'structure_id' => $structureId,
            'period' => '2026-01',
        ]);

        $invoice->assertCreated();
        $this->assertStringStartsWith('FEEINV', (string) $invoice->json('data.invoice_no'));
        $invoice->assertJsonPath('data.total_minor', 600000);
        $invoice->assertJsonPath('data.status', 'unpaid');
    }

    public function test_receipts_update_paid_and_status(): void
    {
        $structureId = $this->seedStructure(600000);
        $studentId = $this->createStudent('ADM-2');

        $invoiceId = (int) $this->authCompany()->postJson('/api/company/school/fee-invoices', [
            'student_id' => $studentId,
            'structure_id' => $structureId,
            'period' => '2026-01',
        ])->json('data.id');

        $partial = $this->authCompany()->postJson("/api/company/school/fee-invoices/{$invoiceId}/receipts", [
            'amount_minor' => 200000,
        ]);
        $partial->assertOk()
            ->assertJsonPath('data.paid_minor', 200000)
            ->assertJsonPath('data.status', 'partial');

        $final = $this->authCompany()->postJson("/api/company/school/fee-invoices/{$invoiceId}/receipts", [
            'amount_minor' => 400000,
        ]);
        $final->assertOk()
            ->assertJsonPath('data.paid_minor', 600000)
            ->assertJsonPath('data.status', 'paid');

        // Overpayment is rejected.
        $this->authCompany()->postJson("/api/company/school/fee-invoices/{$invoiceId}/receipts", [
            'amount_minor' => 1000,
        ])->assertStatus(422)->assertJsonValidationErrors('amount_minor');
    }

    public function test_invoice_and_receipt_post_to_the_ledger(): void
    {
        $structureId = $this->seedStructure(600000);
        $studentId = $this->createStudent('ADM-LEDGER');

        $invoiceId = (int) $this->authCompany()->postJson('/api/company/school/fee-invoices', [
            'student_id' => $studentId,
            'structure_id' => $structureId,
            'period' => '2026-01',
        ])->assertCreated()->json('data.id');

        $company = DB::connection('company');
        $receivable = (int) $company->table('company_accounts')->where('code', 'SUNDRY_DEBTORS')->value('id');
        $income = (int) $company->table('company_accounts')->where('code', 'SERVICE_SALES')->value('id');

        // Invoice → Dr fee receivable / Cr fee income, balanced.
        $voucher = $company->table('vouchers')
            ->where('source_type', 'school_fee_invoice')->where('source_id', $invoiceId)->first();
        $this->assertNotNull($voucher, 'The fee invoice did not post a ledger voucher.');

        $details = $company->table('voucher_details')->where('voucher_id', $voucher->id)->get();
        $this->assertSame(600000, (int) $details->where('type', 'D')->sum('amount'));
        $this->assertSame(600000, (int) $details->where('type', 'C')->sum('amount'));
        $this->assertTrue($details->contains(
            fn ($d): bool => (int) $d->company_account_id === $receivable && $d->type === 'D'
        ), 'The invoice voucher is missing the receivable debit.');
        $this->assertTrue($details->contains(
            fn ($d): bool => (int) $d->company_account_id === $income && $d->type === 'C'
        ), 'The invoice voucher is missing the income credit.');

        // Bank receipt → Dr bank / Cr fee receivable.
        $this->authCompany()->postJson("/api/company/school/fee-invoices/{$invoiceId}/receipts", [
            'amount_minor' => 600000,
            'method' => 'bank',
        ])->assertOk();

        $bank = (int) $company->table('company_accounts')->where('code', 'BANK')->value('id');
        $receiptVoucher = $company->table('vouchers')->where('source_type', 'school_fee_receipt')->first();
        $this->assertNotNull($receiptVoucher, 'The fee receipt did not post a ledger voucher.');

        $receiptDetails = $company->table('voucher_details')->where('voucher_id', $receiptVoucher->id)->get();
        $this->assertTrue($receiptDetails->contains(
            fn ($d): bool => (int) $d->company_account_id === $bank && $d->type === 'D'
        ), 'The receipt voucher is missing the bank debit.');
        $this->assertTrue($receiptDetails->contains(
            fn ($d): bool => (int) $d->company_account_id === $receivable && $d->type === 'C'
        ), 'The receipt voucher is missing the receivable credit.');
    }

    public function test_cancelling_an_unpaid_invoice_reverses_the_ledger(): void
    {
        $structureId = $this->seedStructure(100000);
        $studentId = $this->createStudent('ADM-CANCEL');

        $invoiceId = (int) $this->authCompany()->postJson('/api/company/school/fee-invoices', [
            'student_id' => $studentId,
            'structure_id' => $structureId,
            'period' => '2026-01',
        ])->json('data.id');

        $this->authCompany()->postJson("/api/company/school/fee-invoices/{$invoiceId}/cancel")
            ->assertOk();

        $reversal = DB::connection('company')->table('vouchers')
            ->where('source_type', 'school_fee_invoice_cancelled')->where('source_id', $invoiceId)->first();

        $this->assertNotNull($reversal, 'Cancelling an unpaid invoice did not reverse the ledger posting.');
    }

    public function test_invoice_with_payments_cannot_be_cancelled(): void
    {
        $structureId = $this->seedStructure(100000);
        $studentId = $this->createStudent('ADM-3');

        $invoiceId = (int) $this->authCompany()->postJson('/api/company/school/fee-invoices', [
            'student_id' => $studentId,
            'structure_id' => $structureId,
            'period' => '2026-01',
        ])->json('data.id');

        $this->authCompany()->postJson("/api/company/school/fee-invoices/{$invoiceId}/receipts", [
            'amount_minor' => 50000,
        ])->assertOk();

        $this->authCompany()->postJson("/api/company/school/fee-invoices/{$invoiceId}/cancel")
            ->assertStatus(422);
    }

    private function seedStructure(int $total): int
    {
        $head = $this->createHead('H-'.uniqid(), 'Head');

        return (int) $this->authCompany()->postJson('/api/company/school/fee-structures', [
            'name' => 'Structure '.uniqid(),
            'lines' => [['fee_head_id' => $head, 'amount_minor' => $total]],
        ])->json('data.id');
    }

    private function createHead(string $code, string $name): int
    {
        return (int) $this->authCompany()->postJson('/api/company/school/fee-heads', [
            'name' => $name,
            'code' => $code,
        ])->assertCreated()->json('data.id');
    }

    private function createStudent(string $admissionNo): int
    {
        return (int) $this->authCompany()->postJson('/api/company/school/students', [
            'admission_no' => $admissionNo,
        ])->assertCreated()->json('data.id');
    }
}
