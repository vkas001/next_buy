<?php

declare(strict_types=1);

namespace Tests\Feature\Hospital;

use Ibiz\Modules\Masters\Database\Seeders\NumberingTypeSeeder;
use Tests\TenantTestCase;

/**
 * Hospital lab (LIS): test catalogue CRUD, numbered lab orders with
 * server-computed totals, the order status machine and per-line results.
 */
class HospitalLabApiTest extends TenantTestCase
{
    use InteractsWithHospitalCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installHospitalModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);

        // Lab order numbers come from masters numbering.
        $this->onCompany((int) $this->company->id, fn () => (new NumberingTypeSeeder)->run());
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_lab_test_catalogue_crud(): void
    {
        $id = $this->createLabTest('CBC', 5000);

        $this->authCompany()->getJson('/api/company/hospital/lab-tests')
            ->assertOk()
            ->assertJsonFragment(['id' => $id, 'code' => 'CBC']);

        $this->authCompany()->putJson('/api/company/hospital/lab-tests/'.$id, [
            'name' => 'Complete Blood Count',
            'code' => 'CBC',
            'price_minor' => 6000,
        ])->assertOk()->assertJsonPath('data.price_minor', 6000);

        // Duplicate code rejected.
        $this->authCompany()->postJson('/api/company/hospital/lab-tests', [
            'name' => 'Duplicate',
            'code' => 'CBC',
        ])->assertStatus(422)->assertJsonValidationErrors('code');
    }

    public function test_lab_order_is_numbered_with_server_computed_totals(): void
    {
        $patientId = $this->createPatient('MRN-1');
        $cbc = $this->createLabTest('CBC', 5000);
        $esr = $this->createLabTest('ESR', 2000);

        $order = $this->authCompany()->postJson('/api/company/hospital/lab-orders', [
            'patient_id' => $patientId,
            'lines' => [
                ['lab_test_id' => $cbc, 'quantity' => 1, 'price_minor' => 5000],
                ['lab_test_id' => $esr, 'quantity' => 2, 'price_minor' => 2000],
            ],
        ]);

        $order->assertCreated();
        $this->assertStringStartsWith('LAB', (string) $order->json('data.order_no'));
        $order->assertJsonPath('data.total_minor', 9000);
        $order->assertJsonPath('data.status', 'ordered');
    }

    public function test_order_status_machine_rejects_illegal_transitions(): void
    {
        $orderId = $this->seedOrder();

        $this->authCompany()->postJson("/api/company/hospital/lab-orders/{$orderId}/status", ['status' => 'in_progress'])
            ->assertOk()->assertJsonPath('data.status', 'in_progress');
        $this->authCompany()->postJson("/api/company/hospital/lab-orders/{$orderId}/status", ['status' => 'completed'])
            ->assertOk()->assertJsonPath('data.status', 'completed');

        // Completed is terminal.
        $this->authCompany()->postJson("/api/company/hospital/lab-orders/{$orderId}/status", ['status' => 'in_progress'])
            ->assertStatus(422);
    }

    public function test_a_line_result_can_be_recorded(): void
    {
        $orderId = $this->seedOrder();

        $lineId = $this->authCompany()->getJson("/api/company/hospital/lab-orders/{$orderId}")
            ->json('data.lines.0.id');

        $this->authCompany()->postJson("/api/company/hospital/lab-order-lines/{$lineId}/result", [
            'result_value' => 13.5,
            'result_flag' => 'normal',
        ])->assertOk()
            ->assertJsonPath('data.result_flag', 'normal')
            ->assertJsonPath('data.result_value', 13.5);
    }

    private function seedOrder(): int
    {
        $patientId = $this->createPatient('MRN-'.uniqid());
        $testId = $this->createLabTest('T-'.uniqid(), 3000);

        return (int) $this->authCompany()->postJson('/api/company/hospital/lab-orders', [
            'patient_id' => $patientId,
            'lines' => [['lab_test_id' => $testId, 'quantity' => 1, 'price_minor' => 3000]],
        ])->json('data.id');
    }

    private function createLabTest(string $code, int $priceMinor): int
    {
        return (int) $this->authCompany()->postJson('/api/company/hospital/lab-tests', [
            'name' => 'Test '.$code,
            'code' => $code,
            'price_minor' => $priceMinor,
        ])->assertCreated()->json('data.id');
    }

    private function createPatient(string $patientNo): int
    {
        return (int) $this->authCompany()->postJson('/api/company/hospital/patients', [
            'patient_no' => $patientNo,
        ])->assertCreated()->json('data.id');
    }
}
