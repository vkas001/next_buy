<?php

declare(strict_types=1);

namespace Tests\Feature\Hrm;

/**
 * Regression coverage for the HRM audit fixes: company-context enforcement,
 * soft-delete-aware uniqueness/relations, scoped restore, list-vs-detail PII,
 * and grade range validation.
 */
class HrmFixesTest extends HrmTenantTestCase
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

    public function test_hrm_requires_a_company_context(): void
    {
        // No X-Company-ID header → the company-context guard rejects the write
        // surface rather than letting CompanyScoped models query the tenant DB.
        $this->actingAsManagementUser()
            ->getJson('/api/company/hrm/departments')
            ->assertStatus(422)
            ->assertJsonPath('errors.company_id.0', 'A company context is required for HRM operations.');
    }

    public function test_restore_endpoint_untrashes_a_department(): void
    {
        $create = $this->authCompany()->postJson('/api/company/hrm/departments', ['name' => 'Temp', 'code' => 'TMP']);
        $id = (int) $create->json('data.id');

        $this->authCompany()->deleteJson("/api/company/hrm/departments/{$id}")->assertNoContent();
        $this->authCompany()->getJson('/api/company/hrm/departments')->assertJsonCount(0, 'data');

        $this->authCompany()->postJson("/api/company/hrm/departments/{$id}/restore")
            ->assertOk()
            ->assertJsonPath('data.id', $id);

        $this->authCompany()->getJson('/api/company/hrm/departments')->assertJsonCount(1, 'data');
    }

    public function test_a_soft_deleted_department_code_can_be_reused(): void
    {
        $create = $this->authCompany()->postJson('/api/company/hrm/departments', ['name' => 'Sales', 'code' => 'SAL']);
        $id = (int) $create->json('data.id');

        $this->authCompany()->deleteJson("/api/company/hrm/departments/{$id}")->assertNoContent();

        $this->authCompany()->postJson('/api/company/hrm/departments', ['name' => 'Sales 2', 'code' => 'SAL'])
            ->assertCreated();
    }

    public function test_a_soft_deleted_department_cannot_be_used_as_a_parent(): void
    {
        $parent = $this->authCompany()->postJson('/api/company/hrm/departments', ['name' => 'Parent', 'code' => 'PAR']);
        $parentId = (int) $parent->json('data.id');

        $this->authCompany()->deleteJson("/api/company/hrm/departments/{$parentId}")->assertNoContent();

        $this->authCompany()->postJson('/api/company/hrm/departments', [
            'name' => 'Child',
            'code' => 'CHD',
            'parent_id' => $parentId,
        ])->assertStatus(422)->assertJsonValidationErrors('parent_id');
    }

    public function test_employee_list_omits_statutory_ids_but_show_includes_them(): void
    {
        $create = $this->authCompany()->postJson('/api/company/hrm/employees', [
            'employee_code' => 'EMP-PII',
            'first_name' => 'Sensitive',
            'pan_number' => '123456789',
            'ssf_number' => 'SSF-1',
        ]);

        $create->assertCreated()->assertJsonPath('data.pan_number', '123456789');
        $id = (int) $create->json('data.id');

        $listRow = $this->authCompany()->getJson('/api/company/hrm/employees')->json('data.0');

        $this->assertArrayNotHasKey('pan_number', $listRow);
        $this->assertArrayNotHasKey('ssf_number', $listRow);

        $this->authCompany()->getJson("/api/company/hrm/employees/{$id}")
            ->assertOk()
            ->assertJsonPath('data.pan_number', '123456789');
    }

    public function test_grade_max_minor_must_be_gte_min_minor_on_partial_update(): void
    {
        $grade = $this->authCompany()->postJson('/api/company/hrm/grades', [
            'name' => 'G1',
            'min_minor' => 5,
            'max_minor' => 10,
        ]);

        $grade->assertCreated();
        $id = (int) $grade->json('data.id');

        $this->authCompany()->putJson("/api/company/hrm/grades/{$id}", ['max_minor' => 4])
            ->assertStatus(422)
            ->assertJsonValidationErrors('max_minor');
    }
}
