<?php

declare(strict_types=1);

namespace Tests\Feature\Hrm;

use Ibiz\Modules\Hrm\Models\HrmEmployee;
use Illuminate\Support\Facades\DB;

/**
 * H2 (thin) — HRM employees: employee-first creation, optional login link,
 * lifecycle, permission gating and cross-company isolation.
 */
class HrmEmployeeApiTest extends HrmTenantTestCase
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

    public function test_employee_is_created_without_a_login(): void
    {
        $response = $this->authCompany()->postJson('/api/company/hrm/employees', [
            'employee_code' => 'EMP-001',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'phone' => '+977-9800000000',
            'status' => 'active',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.employee_code', 'EMP-001')
            ->assertJsonPath('data.full_name', 'Ada Lovelace')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.has_login', false)
            ->assertJsonPath('data.user_id', null);
    }

    public function test_duplicate_employee_code_is_rejected(): void
    {
        $this->authCompany()->postJson('/api/company/hrm/employees', [
            'employee_code' => 'EMP-100',
            'first_name' => 'Grace',
        ])->assertCreated();

        $this->authCompany()->postJson('/api/company/hrm/employees', [
            'employee_code' => 'EMP-100',
            'first_name' => 'Hopper',
        ])->assertStatus(422)->assertJsonValidationErrors('employee_code');
    }

    public function test_employee_lifecycle_and_termination(): void
    {
        $create = $this->authCompany()->postJson('/api/company/hrm/employees', [
            'employee_code' => 'EMP-200',
            'first_name' => 'Alan',
            'last_name' => 'Turing',
        ]);

        $create->assertCreated()->assertJsonPath('data.status', 'draft');
        $id = (int) $create->json('data.id');

        $this->authCompany()->putJson("/api/company/hrm/employees/{$id}", ['status' => 'active'])
            ->assertOk()
            ->assertJsonPath('data.status', 'active');

        // Termination must go through the dedicated action, never an update.
        $this->authCompany()->putJson("/api/company/hrm/employees/{$id}", ['status' => 'terminated'])
            ->assertStatus(422);

        $this->authCompany()->postJson("/api/company/hrm/employees/{$id}/terminate", ['exited_on' => '2026-09-30'])
            ->assertOk()
            ->assertJsonPath('data.status', 'terminated')
            ->assertJsonPath('data.exited_on', '2026-09-30');

        // Terminal — no return to active.
        $this->authCompany()->putJson("/api/company/hrm/employees/{$id}", ['status' => 'active'])
            ->assertStatus(422);
    }

    public function test_login_can_be_linked_and_is_unique(): void
    {
        $userId = $this->createCompanyUser('ada.login');
        $otherUserId = $this->createCompanyUser('grace.login');

        $create = $this->authCompany()->postJson('/api/company/hrm/employees', [
            'employee_code' => 'EMP-300',
            'first_name' => 'Ada',
        ]);
        $id = (int) $create->json('data.id');

        $this->authCompany()->postJson("/api/company/hrm/employees/{$id}/link-login", ['user_id' => $userId])
            ->assertOk()
            ->assertJsonPath('data.user_id', $userId)
            ->assertJsonPath('data.has_login', true);

        // Same employee cannot link another login.
        $this->authCompany()->postJson("/api/company/hrm/employees/{$id}/link-login", ['user_id' => $otherUserId])
            ->assertStatus(422);

        // A login cannot be linked to a second employee.
        $second = $this->authCompany()->postJson('/api/company/hrm/employees', [
            'employee_code' => 'EMP-301',
            'first_name' => 'Grace',
        ]);
        $secondId = (int) $second->json('data.id');

        $this->authCompany()->postJson("/api/company/hrm/employees/{$secondId}/link-login", ['user_id' => $userId])
            ->assertStatus(422);
    }

    public function test_termination_deactivates_the_linked_login(): void
    {
        $userId = $this->createCompanyUser('terminate.me');

        $create = $this->authCompany()->postJson('/api/company/hrm/employees', [
            'employee_code' => 'EMP-400',
            'first_name' => 'Ian',
            'status' => 'active',
        ]);
        $id = (int) $create->json('data.id');

        $this->authCompany()->postJson("/api/company/hrm/employees/{$id}/link-login", ['user_id' => $userId])->assertOk();

        $this->authCompany()->postJson("/api/company/hrm/employees/{$id}/terminate")->assertOk();

        $this->assertFalse((bool) DB::connection('company')->table('users')->where('id', $userId)->value('is_active'));
    }

    public function test_employee_write_requires_permission(): void
    {
        [$token] = $this->createUserWithRole($this->accountantRole, 'hrm-emp-no-perms');

        $this->withCompanyToken($token)
            ->postJson('/api/company/hrm/employees', ['employee_code' => 'EMP-500', 'first_name' => 'Nope'])
            ->assertForbidden();

        $this->assertSame(0, HrmEmployee::query()->count());
    }

    public function test_cross_company_employees_are_isolated(): void
    {
        $companyB = $this->provisionSecondCompany();

        $employeeB = $this->onCompany((int) $companyB->id, fn (): HrmEmployee => HrmEmployee::create([
            'employee_code' => 'B-001',
            'first_name' => 'Company B',
            'status' => 'active',
        ]));

        $this->actingAsManagementUser()
            ->withHeader('X-Company-ID', (string) $companyB->id)
            ->getJson('/api/company/hrm/employees')
            ->assertForbidden();

        $ids = collect($this->authCompany()->getJson('/api/company/hrm/employees')->json('data'))->pluck('id')->all();

        $this->assertNotContains($employeeB->id, $ids);
    }

    private function createCompanyUser(string $username): int
    {
        return (int) DB::connection('company')->table('users')->insertGetId([
            'name' => $username,
            'username' => $username,
            'email' => $username.'@example.test',
            'password' => bcrypt('secret-password'),
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
