<?php

declare(strict_types=1);

namespace Tests\Feature\Hrm;

/**
 * H13 — HRM org chart: cost centres (company master + employee assignment) and
 * the reporting-line tree endpoint.
 */
class HrmOrgChartApiTest extends HrmTenantTestCase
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

    public function test_cost_centre_crud_and_employee_assignment(): void
    {
        $create = $this->authCompany()->postJson('/api/company/hrm/cost-centres', [
            'name' => 'Head Office',
            'code' => 'CC-HO',
        ]);

        $create->assertCreated()->assertJsonPath('data.code', 'CC-HO');
        $id = (int) $create->json('data.id');

        $list = $this->authCompany()->getJson('/api/company/hrm/cost-centres');
        $list->assertOk()->assertJsonCount(1, 'data');
        $this->assertArrayHasKey('meta', $list->json());

        $this->authCompany()->putJson("/api/company/hrm/cost-centres/{$id}", ['name' => 'Head Office HQ'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Head Office HQ');

        $employee = $this->authCompany()->postJson('/api/company/hrm/employees', [
            'employee_code' => 'EMP-CC1',
            'first_name' => 'Costly',
            'cost_centre_id' => $id,
        ]);

        $employee->assertCreated()
            ->assertJsonPath('data.cost_centre_id', $id)
            ->assertJsonPath('data.cost_centre.code', 'CC-HO');
    }

    public function test_duplicate_cost_centre_code_and_unknown_reference_are_rejected(): void
    {
        $this->authCompany()->postJson('/api/company/hrm/cost-centres', ['name' => 'Ops', 'code' => 'CC-OPS'])->assertCreated();

        $this->authCompany()->postJson('/api/company/hrm/cost-centres', ['name' => 'Ops 2', 'code' => 'CC-OPS'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');

        $this->authCompany()->postJson('/api/company/hrm/employees', [
            'employee_code' => 'EMP-CC2',
            'first_name' => 'Bad',
            'cost_centre_id' => 999999,
        ])->assertStatus(422)->assertJsonValidationErrors('cost_centre_id');
    }

    public function test_org_chart_builds_the_reporting_tree(): void
    {
        $managerId = (int) $this->authCompany()->postJson('/api/company/hrm/employees', [
            'employee_code' => 'EMP-MGR',
            'first_name' => 'Mona',
            'last_name' => 'Manager',
        ])->json('data.id');

        $this->authCompany()->postJson('/api/company/hrm/employees', [
            'employee_code' => 'EMP-R1',
            'first_name' => 'Raj',
            'reporting_manager_id' => $managerId,
        ])->assertCreated();

        $this->authCompany()->postJson('/api/company/hrm/employees', [
            'employee_code' => 'EMP-R2',
            'first_name' => 'Rita',
            'reporting_manager_id' => $managerId,
        ])->assertCreated();

        // An unmanaged employee is its own root.
        $this->authCompany()->postJson('/api/company/hrm/employees', [
            'employee_code' => 'EMP-ROOT',
            'first_name' => 'Rex',
        ])->assertCreated();

        $response = $this->authCompany()->getJson('/api/company/hrm/org-chart');

        $response->assertOk()->assertJsonPath('data.total', 4);

        $roots = collect($response->json('data.roots'));
        $this->assertCount(2, $roots);

        $manager = $roots->firstWhere('employee_code', 'EMP-MGR');
        $this->assertNotNull($manager);
        $this->assertSame(2, $manager['direct_reports_count']);
        $this->assertSame(
            ['EMP-R1', 'EMP-R2'],
            collect($manager['reports'])->pluck('employee_code')->sort()->values()->all(),
        );
    }

    public function test_org_chart_can_be_scoped_to_a_subtree(): void
    {
        $managerId = (int) $this->authCompany()->postJson('/api/company/hrm/employees', [
            'employee_code' => 'EMP-MGR2',
            'first_name' => 'Mona',
        ])->json('data.id');

        $this->authCompany()->postJson('/api/company/hrm/employees', [
            'employee_code' => 'EMP-S1',
            'first_name' => 'Sam',
            'reporting_manager_id' => $managerId,
        ])->assertCreated();

        $this->authCompany()->postJson('/api/company/hrm/employees', [
            'employee_code' => 'EMP-OTHER',
            'first_name' => 'Olive',
        ])->assertCreated();

        $response = $this->authCompany()->getJson("/api/company/hrm/org-chart?root_id={$managerId}");

        $response->assertOk();
        $roots = $response->json('data.roots');
        $this->assertCount(1, $roots);
        $this->assertSame('EMP-MGR2', $roots[0]['employee_code']);
        $this->assertSame(1, $roots[0]['direct_reports_count']);
    }

    public function test_a_reporting_line_cycle_does_not_recurse_forever(): void
    {
        $a = (int) $this->authCompany()->postJson('/api/company/hrm/employees', [
            'employee_code' => 'EMP-A',
            'first_name' => 'Ann',
        ])->json('data.id');

        $b = (int) $this->authCompany()->postJson('/api/company/hrm/employees', [
            'employee_code' => 'EMP-B',
            'first_name' => 'Ben',
        ])->json('data.id');

        $this->authCompany()->putJson("/api/company/hrm/employees/{$a}", ['reporting_manager_id' => $b])->assertOk();
        $this->authCompany()->putJson("/api/company/hrm/employees/{$b}", ['reporting_manager_id' => $a])->assertOk();

        $response = $this->authCompany()->getJson('/api/company/hrm/org-chart');

        $response->assertOk()->assertJsonPath('data.total', 2);
        $this->assertCount(1, $response->json('data.roots'));
    }

    public function test_org_chart_and_cost_centres_require_permission(): void
    {
        [$token] = $this->createUserWithRole($this->accountantRole, 'hrm-org-no-perms');

        $this->withCompanyToken($token)->getJson('/api/company/hrm/org-chart')->assertForbidden();
        $this->withCompanyToken($token)->getJson('/api/company/hrm/cost-centres')->assertForbidden();
        $this->withCompanyToken($token)->postJson('/api/company/hrm/cost-centres', ['name' => 'Nope', 'code' => 'NOPE'])
            ->assertForbidden();
    }
}
