<?php

declare(strict_types=1);

namespace Tests\Feature\Pharmacy;

use Tests\TenantTestCase;

/**
 * Pharmacy vertical (company-tier routes under api/company/pharmacy/*): drug
 * and batch CRUD, FEFO dispensing (earliest expiry first), insufficient-stock
 * rejection and server-side total recomputation.
 */
class PharmacyModuleApiTest extends TenantTestCase
{
    use InteractsWithPharmacyCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installPharmacyModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);
        $this->grantPharmacyPermissions();
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_drug_and_batch_crud_is_functional(): void
    {
        $drugId = $this->createDrug('PARA-500');

        $this->authCompany()->getJson('/api/company/pharmacy/drugs')
            ->assertOk()
            ->assertJsonFragment(['id' => $drugId, 'code' => 'PARA-500']);

        $this->authCompany()->getJson('/api/company/pharmacy/drugs/'.$drugId)
            ->assertOk()
            ->assertJsonPath('data.generic_name', 'Acetaminophen');

        $this->authCompany()->putJson('/api/company/pharmacy/drugs/'.$drugId, [
            'name' => 'Paracetamol 500',
            'code' => 'PARA-500',
            'is_controlled' => true,
        ])->assertOk()->assertJsonPath('data.is_controlled', true);

        $this->authCompany()->postJson('/api/company/pharmacy/drugs', [
            'name' => 'Paracetamol',
            'code' => 'PARA-500',
        ])->assertStatus(422)->assertJsonValidationErrors('code');

        $batchId = $this->createBatch($drugId, 'B-001', '2027-06-01', 10);

        $this->authCompany()->getJson('/api/company/pharmacy/batches/'.$batchId)
            ->assertOk()
            ->assertJsonPath('data.batch_no', 'B-001');

        $this->authCompany()->putJson('/api/company/pharmacy/batches/'.$batchId, [
            'drug_id' => $drugId,
            'batch_no' => 'B-001',
            'expiry_date' => '2027-06-01',
            'quantity_received' => 10,
            'mrp_minor' => 2500,
        ])->assertOk()->assertJsonPath('data.mrp_minor', 2500);

        $this->authCompany()->deleteJson('/api/company/pharmacy/batches/'.$batchId)->assertOk();
        $this->authCompany()->deleteJson('/api/company/pharmacy/drugs/'.$drugId)->assertOk();
    }

    public function test_fefo_dispense_decrements_the_earliest_expiry_batch(): void
    {
        $drugId = $this->createDrug('FEFO-1');

        $lateBatchId = $this->createBatch($drugId, 'LATE', '2027-06-01', 5);
        $earlyBatchId = $this->createBatch($drugId, 'EARLY', '2026-01-01', 4);

        $dispenseId = $this->createDispense($drugId, 3.0, 1500);

        $this->authCompany()->postJson('/api/company/pharmacy/dispenses/'.$dispenseId.'/dispense')
            ->assertOk()
            ->assertJsonPath('data.status', 'dispensed')
            ->assertJsonPath('data.lines.0.batch_id', $earlyBatchId);

        $this->assertSame(1.0, $this->batchQuantity($earlyBatchId));
        $this->assertSame(5.0, $this->batchQuantity($lateBatchId));
    }

    public function test_insufficient_stock_is_rejected_and_leaves_stock_untouched(): void
    {
        $drugId = $this->createDrug('LOW-1');
        $batchId = $this->createBatch($drugId, 'ONLY', '2027-06-01', 2);

        $dispenseId = $this->createDispense($drugId, 5.0, 1000);

        $this->authCompany()->postJson('/api/company/pharmacy/dispenses/'.$dispenseId.'/dispense')
            ->assertStatus(422)
            ->assertJsonValidationErrors('lines');

        $this->assertSame(2.0, $this->batchQuantity($batchId));
        $this->authCompany()->getJson('/api/company/pharmacy/dispenses/'.$dispenseId)
            ->assertOk()
            ->assertJsonPath('data.status', 'draft');
    }

    public function test_dispense_total_is_recomputed_server_side(): void
    {
        $drugId = $this->createDrug('TOTAL-1');
        $this->createBatch($drugId, 'T-1', '2027-06-01', 20);

        $response = $this->authCompany()->postJson('/api/company/pharmacy/dispenses', [
            'lines' => [
                ['drug_id' => $drugId, 'quantity' => 2, 'unit_price_minor' => 1500],
                ['drug_id' => $drugId, 'quantity' => 1, 'unit_price_minor' => 2500],
            ],
            'total_minor' => 1,
        ]);

        $response->assertCreated();
        $this->assertSame(5500, $response->json('data.total_minor'));

        $this->authCompany()->postJson('/api/company/pharmacy/dispenses/'.$response->json('data.id').'/dispense')
            ->assertOk()
            ->assertJsonPath('data.total_minor', 5500);

        // Returning restores every allocated batch.
        $this->authCompany()->postJson('/api/company/pharmacy/dispenses/'.$response->json('data.id').'/return')
            ->assertOk()
            ->assertJsonPath('data.status', 'returned');
    }

    public function test_expiry_report_lists_in_window_batches_with_stock_ordered_by_expiry(): void
    {
        $drugId = $this->createDrug('EXP-1');

        $soonId = $this->createBatch($drugId, 'SOON', now()->addDays(30)->toDateString(), 5);
        $edgeId = $this->createBatch($drugId, 'EDGE', now()->addDays(90)->toDateString(), 3);
        $farId = $this->createBatch($drugId, 'FAR', now()->addDays(365)->toDateString(), 4);
        $pastId = $this->createBatch($drugId, 'PAST', now()->subDay()->toDateString(), 6);
        $emptyId = $this->createBatch($drugId, 'EMPTY', now()->addDays(10)->toDateString(), 0);

        $response = $this->authCompany()
            ->getJson('/api/company/pharmacy/reports/expiry?within_days=90');

        $response->assertOk();

        $rows = $response->json('data');
        $this->assertSame([$soonId, $edgeId], array_column($rows, 'id'));

        // Earliest expiry first.
        $this->assertSame('SOON', $rows[0]['batch_no']);
        $this->assertSame(5.0, (float) $rows[0]['quantity_on_hand']);
        $this->assertSame(30, $rows[0]['days_to_expiry']);

        // Far-future, already-expired and out-of-stock batches are excluded.
        $this->assertNotContains($farId, array_column($rows, 'id'));
        $this->assertNotContains($pastId, array_column($rows, 'id'));
        $this->assertNotContains($emptyId, array_column($rows, 'id'));
    }

    public function test_expiry_report_validates_the_window(): void
    {
        $this->authCompany()
            ->getJson('/api/company/pharmacy/reports/expiry?within_days=0')
            ->assertStatus(422)
            ->assertJsonValidationErrors('within_days');
    }

    public function test_controlled_register_returns_only_controlled_lines_in_range(): void
    {
        $controlledId = $this->createDrug('CTRL-1', true);
        $plainId = $this->createDrug('PLAIN-1');

        $this->createBatch($controlledId, 'C-1', now()->addDays(200)->toDateString(), 10);
        $this->createBatch($plainId, 'P-1', now()->addDays(200)->toDateString(), 10);

        $controlledDispenseId = $this->createDispense($controlledId, 2.0, 1000, 555);
        $this->authCompany()
            ->postJson("/api/company/pharmacy/dispenses/{$controlledDispenseId}/dispense")
            ->assertOk();

        $plainDispenseId = $this->createDispense($plainId, 1.0, 1000, 556);
        $this->authCompany()
            ->postJson("/api/company/pharmacy/dispenses/{$plainDispenseId}/dispense")
            ->assertOk();

        $from = now()->subDay()->toDateString();
        $to = now()->addDay()->toDateString();

        $response = $this->authCompany()
            ->getJson("/api/company/pharmacy/reports/controlled?from={$from}&to={$to}");

        $response->assertOk()->assertJsonCount(1, 'data');

        $row = $response->json('data.0');
        $this->assertSame($controlledId, (int) $row['drug_id']);
        $this->assertSame(555, (int) $row['patient_party_profile_id']);
        $this->assertSame('2.000', (string) $row['quantity']);
        $this->assertSame($controlledDispenseId, (int) $row['dispense_id']);
    }

    public function test_controlled_register_honours_the_date_range(): void
    {
        $controlledId = $this->createDrug('CTRL-2', true);
        $this->createBatch($controlledId, 'C-2', now()->addDays(200)->toDateString(), 10);

        $dispenseId = $this->createDispense($controlledId, 1.0, 1000, 777);
        $this->authCompany()
            ->postJson("/api/company/pharmacy/dispenses/{$dispenseId}/dispense")
            ->assertOk();

        // A window entirely before the dispense returns nothing.
        $from = now()->subDays(10)->toDateString();
        $to = now()->subDays(5)->toDateString();

        $this->authCompany()
            ->getJson("/api/company/pharmacy/reports/controlled?from={$from}&to={$to}")
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_routes_are_registered_under_the_pharmacy_prefix(): void
    {
        $this->authCompany()->getJson('/api/company/pharmacy/drugs')->assertOk();
        $this->authCompany()->getJson('/api/company/pharmacy/batches')->assertOk();
        $this->authCompany()->getJson('/api/company/pharmacy/dispenses')->assertOk();
    }

    private function createDrug(string $code, bool $controlled = false): int
    {
        $response = $this->authCompany()->postJson('/api/company/pharmacy/drugs', [
            'name' => 'Paracetamol',
            'code' => $code,
            'generic_name' => 'Acetaminophen',
            'form' => 'tablet',
            'strength' => '500mg',
            'is_controlled' => $controlled,
        ]);

        $response->assertCreated();

        return (int) $response->json('data.id');
    }

    private function createBatch(int $drugId, string $batchNo, string $expiryDate, float $quantity): int
    {
        $response = $this->authCompany()->postJson('/api/company/pharmacy/batches', [
            'drug_id' => $drugId,
            'batch_no' => $batchNo,
            'expiry_date' => $expiryDate,
            'quantity_received' => $quantity,
            'cost_minor' => 1000,
            'mrp_minor' => 1500,
        ]);

        $response->assertCreated();

        return (int) $response->json('data.id');
    }

    private function createDispense(int $drugId, float $quantity, int $unitPriceMinor, ?int $patientId = null): int
    {
        $response = $this->authCompany()->postJson('/api/company/pharmacy/dispenses', [
            'patient_party_profile_id' => $patientId,
            'lines' => [
                ['drug_id' => $drugId, 'quantity' => $quantity, 'unit_price_minor' => $unitPriceMinor],
            ],
        ]);

        $response->assertCreated();

        return (int) $response->json('data.id');
    }

    private function batchQuantity(int $batchId): float
    {
        $response = $this->authCompany()->getJson('/api/company/pharmacy/batches/'.$batchId);
        $response->assertOk();

        return (float) $response->json('data.quantity_on_hand');
    }
}
