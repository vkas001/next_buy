<?php

declare(strict_types=1);

namespace Tests\Feature\Hrm;

/**
 * H13 — HRM analytics: read-only headcount / attrition aggregates, plus the
 * graceful degradation of metrics whose source tables are not shipped yet
 * (attendance H4, payroll H7, recruitment H9).
 */
class HrmAnalyticsApiTest extends HrmTenantTestCase
{
    use InteractsWithHrmCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installHrmModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_headcount_and_attrition_aggregates(): void
    {
        $this->authCompany()->postJson('/api/company/hrm/employees', [
            'employee_code' => 'EMP-A1',
            'first_name' => 'Active',
            'status' => 'active',
            'joined_on' => '2026-01-10',
        ])->assertCreated();

        $this->authCompany()->postJson('/api/company/hrm/employees', [
            'employee_code' => 'EMP-L1',
            'first_name' => 'Leaver',
            'status' => 'on_leave',
            'joined_on' => '2026-02-01',
        ])->assertCreated();

        $this->authCompany()->postJson('/api/company/hrm/employees', [
            'employee_code' => 'EMP-T1',
            'first_name' => 'Terminated',
            'status' => 'terminated',
            'joined_on' => '2025-05-01',
            'exited_on' => '2026-03-15',
        ])->assertCreated();

        $response = $this->authCompany()->getJson('/api/company/hrm/analytics?from=2026-01-01&to=2026-12-31');

        $response->assertOk()
            ->assertJsonPath('data.headcount.total', 3)
            ->assertJsonPath('data.headcount.by_status.active', 1)
            ->assertJsonPath('data.headcount.by_status.on_leave', 1)
            ->assertJsonPath('data.headcount.by_status.terminated', 1)
            ->assertJsonPath('data.attrition.joiners', 2)
            ->assertJsonPath('data.attrition.exits', 1)
            ->assertJsonPath('data.attrition.opening_headcount', 1)
            ->assertJsonPath('data.attrition.closing_headcount', 2);
    }

    public function test_absenteeism_payroll_and_funnel_degrade_to_null_without_source_tables(): void
    {
        $response = $this->authCompany()->getJson('/api/company/hrm/analytics');

        $response->assertOk()
            ->assertJsonPath('data.absenteeism', null)
            ->assertJsonPath('data.payroll_cost', null)
            ->assertJsonPath('data.recruitment_funnel', null)
            ->assertJsonPath('data.sources.attendance', false)
            ->assertJsonPath('data.sources.payroll', false)
            ->assertJsonPath('data.sources.recruitment', false);
    }

    public function test_headcount_is_grouped_by_org_dimensions(): void
    {
        $departmentId = (int) $this->authCompany()->postJson('/api/company/hrm/departments', [
            'name' => 'Engineering',
            'code' => 'ENG',
        ])->json('data.id');

        $costCentreId = (int) $this->authCompany()->postJson('/api/company/hrm/cost-centres', [
            'name' => 'Engineering CC',
            'code' => 'CC-ENG',
        ])->json('data.id');

        $this->authCompany()->postJson('/api/company/hrm/employees', [
            'employee_code' => 'EMP-G1',
            'first_name' => 'Grouped',
            'status' => 'active',
            'department_id' => $departmentId,
            'cost_centre_id' => $costCentreId,
        ])->assertCreated();

        $response = $this->authCompany()->getJson('/api/company/hrm/analytics');

        $response->assertOk();
        $byDepartment = collect($response->json('data.headcount.by_department'))->firstWhere('id', $departmentId);
        $byCostCentre = collect($response->json('data.headcount.by_cost_centre'))->firstWhere('id', $costCentreId);

        $this->assertSame('Engineering', $byDepartment['name']);
        $this->assertSame(1, $byDepartment['count']);
        $this->assertSame(1, $byCostCentre['count']);
    }

    public function test_an_inverted_period_is_rejected(): void
    {
        $this->authCompany()->getJson('/api/company/hrm/analytics?from=2026-12-31&to=2026-01-01')
            ->assertStatus(422)
            ->assertJsonValidationErrors('to');
    }

    public function test_analytics_requires_permission(): void
    {
        [$token] = $this->createUserWithRole($this->accountantRole, 'hrm-analytics-no-perms');

        $this->withCompanyToken($token)->getJson('/api/company/hrm/analytics')->assertForbidden();
    }
}
