<?php

declare(strict_types=1);

namespace Tests\Feature\Hospital;

use Tests\TenantTestCase;

/**
 * Hospital wards / IPD: ward + bed catalogue, admission, transfer, discharge,
 * and the occupancy board — with bed occupancy kept in sync.
 */
class HospitalWardApiTest extends TenantTestCase
{
    use InteractsWithHospitalCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installHospitalModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_ward_and_bed_catalogue(): void
    {
        $wardId = $this->createWard('ICU');

        $bed = $this->authCompany()->postJson('/api/company/hospital/beds', [
            'ward_id' => $wardId,
            'number' => '1',
            'category' => 'icu',
            'daily_rate_minor' => 150000,
        ]);

        $bed->assertCreated()->assertJsonPath('data.status', 'available');
        $this->assertSame(150000, $bed->json('data.daily_rate_minor'));

        // Duplicate bed number in the same ward is rejected.
        $this->authCompany()->postJson('/api/company/hospital/beds', [
            'ward_id' => $wardId,
            'number' => '1',
        ])->assertStatus(422)->assertJsonValidationErrors('number');
    }

    public function test_admit_transfer_and_discharge_keep_beds_in_sync(): void
    {
        $wardId = $this->createWard('GEN');
        $bedA = $this->createBed($wardId, 'A', 50000);
        $bedB = $this->createBed($wardId, 'B', 75000);
        $patientId = $this->createPatient('MRN-1');

        $admit = $this->authCompany()->postJson('/api/company/hospital/admissions', [
            'patient_id' => $patientId,
            'bed_id' => $bedA,
        ]);

        $admit->assertCreated();
        $admit->assertJsonPath('data.status', 'admitted');
        $this->assertSame(50000, $admit->json('data.daily_rate_minor'));
        $admissionId = (int) $admit->json('data.id');

        $this->authCompany()->getJson('/api/company/hospital/beds/'.$bedA)
            ->assertOk()->assertJsonPath('data.status', 'occupied');

        // Transfer to bed B frees A and occupies B (rate resnapshotted).
        $transfer = $this->authCompany()->postJson("/api/company/hospital/admissions/{$admissionId}/transfer", [
            'bed_id' => $bedB,
        ]);
        $transfer->assertOk()->assertJsonPath('data.bed_id', $bedB);
        $this->assertSame(75000, $transfer->json('data.daily_rate_minor'));

        $this->authCompany()->getJson('/api/company/hospital/beds/'.$bedA)
            ->assertOk()->assertJsonPath('data.status', 'available');

        // Discharge frees B.
        $this->authCompany()->postJson("/api/company/hospital/admissions/{$admissionId}/discharge", [
            'diagnosis' => 'Recovered',
        ])->assertOk()->assertJsonPath('data.status', 'discharged');

        $this->authCompany()->getJson('/api/company/hospital/beds/'.$bedB)
            ->assertOk()->assertJsonPath('data.status', 'available');
    }

    public function test_admitting_to_an_occupied_bed_is_rejected(): void
    {
        $wardId = $this->createWard('PVT');
        $bedId = $this->createBed($wardId, 'P1', 100000);

        $this->authCompany()->postJson('/api/company/hospital/admissions', [
            'patient_id' => $this->createPatient('MRN-A'),
            'bed_id' => $bedId,
        ])->assertCreated();

        $this->authCompany()->postJson('/api/company/hospital/admissions', [
            'patient_id' => $this->createPatient('MRN-B'),
            'bed_id' => $bedId,
        ])->assertStatus(422)->assertJsonValidationErrors('bed_id');
    }

    public function test_occupancy_board_reports_counts(): void
    {
        $wardId = $this->createWard('OBS');
        $bedA = $this->createBed($wardId, 'O1', 40000);
        $this->createBed($wardId, 'O2', 40000);

        $this->authCompany()->postJson('/api/company/hospital/admissions', [
            'patient_id' => $this->createPatient('MRN-O'),
            'bed_id' => $bedA,
        ])->assertCreated();

        $board = $this->authCompany()->getJson('/api/company/hospital/occupancy');
        $board->assertOk();
        $this->assertSame(2, $board->json('data.summary.total'));
        $this->assertSame(1, $board->json('data.summary.occupied'));
        $this->assertSame(1, $board->json('data.summary.available'));
    }

    private function createWard(string $code): int
    {
        return (int) $this->authCompany()->postJson('/api/company/hospital/wards', [
            'name' => 'Ward '.$code,
            'code' => $code,
        ])->assertCreated()->json('data.id');
    }

    private function createBed(int $wardId, string $number, int $rateMinor): int
    {
        return (int) $this->authCompany()->postJson('/api/company/hospital/beds', [
            'ward_id' => $wardId,
            'number' => $number,
            'daily_rate_minor' => $rateMinor,
        ])->assertCreated()->json('data.id');
    }

    private function createPatient(string $patientNo): int
    {
        return (int) $this->authCompany()->postJson('/api/company/hospital/patients', [
            'patient_no' => $patientNo,
        ])->assertCreated()->json('data.id');
    }
}
