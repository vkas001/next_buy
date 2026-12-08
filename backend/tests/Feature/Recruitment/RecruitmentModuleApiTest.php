<?php

declare(strict_types=1);

namespace Tests\Feature\Recruitment;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * Company-tier recruitment / ATS API (plan §16 H9): requisition approval,
 * postings, the applicant Kanban pipeline (applied -> screened -> interview ->
 * offer -> hired) with the Hired -> hrm_employees soft reference, interviews
 * with scorecards, and offers.
 */
class RecruitmentModuleApiTest extends RecruitmentTestCase
{
    use InteractsWithRecruitmentCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installRecruitmentModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_routes_and_tables_are_registered(): void
    {
        $expected = [
            'recruitment.requisitions.index',
            'recruitment.requisitions.approve',
            'recruitment.postings.store',
            'recruitment.applicants.hire',
            'recruitment.applicants.reject',
            'recruitment.interviews.store',
            'recruitment.offers.store',
        ];

        foreach ($expected as $name) {
            $this->assertTrue(Route::getRoutes()->hasNamedRoute($name), "Expected route [{$name}].");
        }

        $hire = Route::getRoutes()->getByName('recruitment.applicants.hire');
        $this->assertNotNull($hire);
        $this->assertSame('api/company/recruitment/applicants/{id}/hire', $hire->uri());
        $this->assertContains('module.enabled:recruitment', $hire->gatherMiddleware());
        $this->assertContains('ensure.token.tenant.matches', $hire->gatherMiddleware());
        $this->assertContains('permission:recruitment:applicant:hire', $hire->gatherMiddleware());

        foreach (['rec_core_marker', 'rec_job_requisitions', 'rec_job_postings', 'rec_applicants', 'rec_interviews', 'rec_offers'] as $table) {
            $this->assertTrue(Schema::connection('company')->hasTable($table), "Expected table [{$table}].");
        }
    }

    public function test_requisition_crud_and_approval_flow(): void
    {
        $create = $this->authCompany()->postJson('/api/company/recruitment/requisitions', [
            'requisition_no' => 'REQ-2026-001',
            'title' => 'Senior Accountant',
            'position_count' => 2,
            'location' => 'Kathmandu',
            'status' => 'pending_approval',
        ]);

        $create->assertCreated();
        $create->assertJsonPath('data.requisition_no', 'REQ-2026-001');
        $create->assertJsonPath('data.status', 'pending_approval');
        $id = (int) $create->json('data.id');

        $this->authCompany()->postJson("/api/company/recruitment/requisitions/{$id}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.approved_by', $this->managementUser->id);

        // Approving an already-approved requisition is rejected.
        $this->authCompany()->postJson("/api/company/recruitment/requisitions/{$id}/approve")
            ->assertStatus(422);

        $this->authCompany()->getJson("/api/company/recruitment/requisitions/{$id}")
            ->assertOk()
            ->assertJsonPath('data.title', 'Senior Accountant');
    }

    public function test_job_posting_for_requisition(): void
    {
        $requisitionId = (int) $this->authCompany()->postJson('/api/company/recruitment/requisitions', [
            'requisition_no' => 'REQ-2026-002',
            'title' => 'Sales Executive',
        ])->json('data.id');

        $posting = $this->authCompany()->postJson('/api/company/recruitment/postings', [
            'requisition_id' => $requisitionId,
            'title' => 'Sales Executive — Careers',
            'channel' => 'external_board',
            'external_url' => 'https://boards.example.com/jobs/123',
            'status' => 'published',
        ]);

        $posting->assertCreated();
        $posting->assertJsonPath('data.channel', 'external_board');
        $posting->assertJsonPath('data.requisition_id', $requisitionId);

        $this->authCompany()->getJson('/api/company/recruitment/postings?requisition_id='.$requisitionId)
            ->assertOk()
            ->assertJsonPath('data.0.id', (int) $posting->json('data.id'));
    }

    public function test_applicant_pipeline_is_kanban_ordered_and_hire_links_hrm_employee(): void
    {
        $requisitionId = (int) $this->authCompany()->postJson('/api/company/recruitment/requisitions', [
            'requisition_no' => 'REQ-2026-003',
            'title' => 'Developer',
        ])->json('data.id');

        $applied = $this->authCompany()->postJson('/api/company/recruitment/applicants', [
            'requisition_id' => $requisitionId,
            'first_name' => 'Alice',
            'last_name' => 'Sharma',
            'email' => 'alice@example.test',
        ]);

        $applied->assertCreated();
        $applied->assertJsonPath('data.stage', 'applied');
        $applied->assertJsonPath('data.stage_sort', 1);
        $appliedId = (int) $applied->json('data.id');

        $advanced = $this->authCompany()->postJson('/api/company/recruitment/applicants', [
            'requisition_id' => $requisitionId,
            'first_name' => 'Bob',
            'stage' => 'offer',
        ]);
        $advanced->assertCreated();
        $advanced->assertJsonPath('data.stage_sort', 4);

        // Kanban order: pipeline stages come back in stage order, not insert order.
        $this->authCompany()->getJson('/api/company/recruitment/applicants?requisition_id='.$requisitionId)
            ->assertOk()
            ->assertJsonPath('data.0.id', $appliedId)
            ->assertJsonPath('data.0.stage', 'applied')
            ->assertJsonPath('data.1.stage', 'offer');

        // A real HR employee exists to soft-reference on hire.
        $employeeId = (int) DB::connection('company')->table('hrm_employees')->insertGetId([
            'employee_code' => 'EMP-0001',
            'first_name' => 'Alice',
            'status' => 'draft',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $hired = $this->authCompany()->postJson("/api/company/recruitment/applicants/{$appliedId}/hire", [
            'hrm_employee_id' => $employeeId,
        ]);

        $hired->assertOk();
        $hired->assertJsonPath('data.stage', 'hired');
        $hired->assertJsonPath('data.hrm_employee_id', $employeeId);
        $this->assertNotNull($hired->json('data.hired_at'));

        // Hiring twice is rejected.
        $this->authCompany()->postJson("/api/company/recruitment/applicants/{$appliedId}/hire")
            ->assertStatus(422);

        // A hired applicant cannot be rejected.
        $this->authCompany()->postJson("/api/company/recruitment/applicants/{$appliedId}/reject")
            ->assertStatus(422);
    }

    public function test_reject_moves_applicant_to_terminal_stage(): void
    {
        $applicantId = (int) $this->authCompany()->postJson('/api/company/recruitment/applicants', [
            'first_name' => 'Carol',
        ])->json('data.id');

        $this->authCompany()->postJson("/api/company/recruitment/applicants/{$applicantId}/reject")
            ->assertOk()
            ->assertJsonPath('data.stage', 'rejected')
            ->assertJsonPath('data.stage_sort', 98);
    }

    public function test_interview_scorecard_crud(): void
    {
        $applicantId = (int) $this->authCompany()->postJson('/api/company/recruitment/applicants', [
            'first_name' => 'Dave',
        ])->json('data.id');

        $interview = $this->authCompany()->postJson('/api/company/recruitment/interviews', [
            'applicant_id' => $applicantId,
            'round' => 'Technical',
            'mode' => 'video',
            'scheduled_at' => '2026-10-20T09:00:00+00:00',
            'technical_score' => 8,
            'communication_score' => 7,
            'culture_score' => 9,
            'recommendation' => 'hire',
            'status' => 'completed',
        ]);

        $interview->assertCreated();
        $interview->assertJsonPath('data.technical_score', 8);
        $interview->assertJsonPath('data.recommendation', 'hire');
        $interview->assertJsonPath('data.applicant_id', $applicantId);
    }

    public function test_offer_crud(): void
    {
        $applicantId = (int) $this->authCompany()->postJson('/api/company/recruitment/applicants', [
            'first_name' => 'Erin',
        ])->json('data.id');

        $offer = $this->authCompany()->postJson('/api/company/recruitment/offers', [
            'applicant_id' => $applicantId,
            'compensation_summary' => 'As per grade G4',
            'status' => 'sent',
            'offered_on' => '2026-10-21',
        ]);

        $offer->assertCreated();
        $offer->assertJsonPath('data.status', 'sent');
        $offer->assertJsonPath('data.offered_on', '2026-10-21');
    }
}
