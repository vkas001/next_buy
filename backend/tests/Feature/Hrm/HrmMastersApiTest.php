<?php

declare(strict_types=1);

namespace Tests\Feature\Hrm;

use Ibiz\Modules\Hrm\Models\HrmDepartment;

/**
 * H2 (thin) — HRM masters: departments, grades, designations, employment
 * types. CRUD, uniqueness, permission gating and cross-company isolation.
 */
class HrmMastersApiTest extends HrmTenantTestCase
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

    public function test_department_crud_and_list_contract(): void
    {
        $create = $this->authCompany()->postJson('/api/company/hrm/departments', [
            'name' => 'Engineering',
            'code' => 'ENG',
        ]);

        $create->assertCreated()->assertJsonPath('data.name', 'Engineering');
        $id = (int) $create->json('data.id');

        $this->authCompany()->postJson('/api/company/hrm/departments', [
            'name' => 'Finance',
            'code' => 'FIN',
        ])->assertCreated();

        $list = $this->authCompany()->getJson('/api/company/hrm/departments?sort_by=name&sort_dir=asc&per_page=10');

        $list->assertOk()->assertJsonCount(2, 'data');
        $this->assertArrayHasKey('meta', $list->json());
        $this->assertArrayHasKey('links', $list->json());

        $this->authCompany()->putJson("/api/company/hrm/departments/{$id}", ['name' => 'Engineering & Product'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Engineering & Product');

        $this->authCompany()->deleteJson("/api/company/hrm/departments/{$id}")->assertNoContent();

        $this->authCompany()->getJson('/api/company/hrm/departments')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_duplicate_department_code_is_rejected(): void
    {
        $this->authCompany()->postJson('/api/company/hrm/departments', ['name' => 'Sales', 'code' => 'SAL'])->assertCreated();

        $this->authCompany()->postJson('/api/company/hrm/departments', ['name' => 'Sales 2', 'code' => 'SAL'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');
    }

    public function test_designation_can_reference_a_grade_and_department(): void
    {
        $grade = $this->authCompany()->postJson('/api/company/hrm/grades', ['name' => 'G1', 'level' => 1]);
        $grade->assertCreated();
        $gradeId = (int) $grade->json('data.id');

        $department = $this->authCompany()->postJson('/api/company/hrm/departments', ['name' => 'Ops', 'code' => 'OPS']);
        $departmentId = (int) $department->json('data.id');

        $designation = $this->authCompany()->postJson('/api/company/hrm/designations', [
            'title' => 'Operations Lead',
            'code' => 'OPS-LEAD',
            'grade_id' => $gradeId,
            'department_id' => $departmentId,
        ]);

        $designation->assertCreated()
            ->assertJsonPath('data.grade_id', $gradeId)
            ->assertJsonPath('data.department_id', $departmentId)
            ->assertJsonPath('data.grade.id', $gradeId)
            ->assertJsonPath('data.department.id', $departmentId);
    }

    public function test_employment_type_crud(): void
    {
        $create = $this->authCompany()->postJson('/api/company/hrm/employment-types', [
            'name' => 'Permanent',
            'code' => 'PERM',
            'is_paid' => true,
            'leave_eligible' => true,
            'payroll_eligible' => true,
        ]);

        $create->assertCreated()->assertJsonPath('data.code', 'PERM');
        $id = (int) $create->json('data.id');

        $this->authCompany()->putJson("/api/company/hrm/employment-types/{$id}", ['is_paid' => false])
            ->assertOk()
            ->assertJsonPath('data.is_paid', false);
    }

    public function test_masters_require_the_matching_permission(): void
    {
        [$token] = $this->createUserWithRole($this->accountantRole, 'hrm-no-perms');

        $this->withCompanyToken($token)
            ->getJson('/api/company/hrm/departments')
            ->assertForbidden();

        $this->withCompanyToken($token)
            ->postJson('/api/company/hrm/departments', ['name' => 'Nope', 'code' => 'NOPE'])
            ->assertForbidden();

        $this->assertSame(0, HrmDepartment::query()->count());
    }

    public function test_cross_company_masters_are_isolated(): void
    {
        $companyB = $this->provisionSecondCompany();

        $departmentB = $this->onCompany((int) $companyB->id, fn (): HrmDepartment => HrmDepartment::create([
            'name' => 'Company B Department',
            'code' => 'B-DEPT',
        ]));

        // The management user is not assigned to company B.
        $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) $companyB->id)
            ->getJson('/api/company/hrm/departments')
            ->assertForbidden();

        $ids = collect($this->authCompany()->getJson('/api/company/hrm/departments')->json('data'))->pluck('id')->all();

        $this->assertNotContains($departmentB->id, $ids);
    }
}
