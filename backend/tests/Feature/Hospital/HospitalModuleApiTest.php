<?php

declare(strict_types=1);

namespace Tests\Feature\Hospital;

use App\Services\Modules\ModuleManifestParser;
use Ibiz\Modules\Hospital\HospitalServiceProvider;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TenantTestCase;

/**
 * Hospital vertical (company tier): installability, company migrations, route
 * registration, catalog CRUD, patient registration and the encounter workflow
 * (open → add prescriptions → close).
 */
class HospitalModuleApiTest extends TenantTestCase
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

    public function test_module_manifest_is_valid_and_provider_is_discovered(): void
    {
        $base = base_path('packages/modules/hospital');

        $manifest = app(ModuleManifestParser::class)->parse($base);

        $this->assertSame('hospital', $manifest['key']);
        $this->assertSame('Hospital', $manifest['name']);
        $this->assertSame(['company'], $manifest['realms']);
        $this->assertSame('TenantHospital', $manifest['component_name']);
        $this->assertSame('1.0.0', $manifest['version']);
        $this->assertFalse($manifest['is_system']);
        $this->assertSame('company', $manifest['install_scope']);
        $this->assertTrue($manifest['has_company_migrations']);
        $this->assertFalse($manifest['has_tenant_migrations']);
        $this->assertFalse($manifest['has_central_migrations']);
        $this->assertFalse($manifest['multi_instance']);
        $this->assertSame(['hosp_'], $manifest['table_prefixes']);

        $permissions = app(ModuleManifestParser::class)->parsePermissions($base);

        $this->assertContains('hosp_patient:view', $permissions);
        $this->assertContains('hosp_practitioner:create', $permissions);
        $this->assertContains('hosp_encounter:create', $permissions);
        $this->assertContains('hosp_prescription:create', $permissions);

        $this->assertNotNull(app()->getProvider(HospitalServiceProvider::class));
    }

    public function test_company_migration_creates_the_hospital_tables(): void
    {
        $schema = Schema::connection('company');

        foreach ([
            'hosp_departments',
            'hosp_practitioners',
            'hosp_patients',
            'hosp_visit_types',
            'hosp_encounters',
            'hosp_prescriptions',
        ] as $table) {
            $this->assertTrue($schema->hasTable($table), "Missing company table [{$table}].");
        }
    }

    public function test_routes_are_registered_with_the_expected_prefix_and_middleware(): void
    {
        $patients = Route::getRoutes()->getByName('hosp-patients.index');

        $this->assertNotNull($patients);
        $this->assertSame('api/company/hospital/patients', $patients->uri());

        $patientMiddleware = $patients->gatherMiddleware();

        $this->assertContains('auth:api', $patientMiddleware);
        $this->assertContains('module.enabled:hospital', $patientMiddleware);
        $this->assertContains('permission:hosp_patient:view', $patientMiddleware);

        $close = Route::getRoutes()->getByName('hosp-encounters.close');

        $this->assertNotNull($close);
        $this->assertSame('api/company/hospital/encounters/{id}/close', $close->uri());
        $this->assertContains('permission:hosp_encounter:edit', $close->gatherMiddleware());

        $prescriptions = Route::getRoutes()->getByName('hosp-prescriptions.store');

        $this->assertNotNull($prescriptions);
        $this->assertSame('api/company/hospital/encounters/{id}/prescriptions', $prescriptions->uri());
        $this->assertContains('permission:hosp_prescription:create', $prescriptions->gatherMiddleware());
    }

    public function test_departments_catalog_supports_crud(): void
    {
        $create = $this->authCompany()->postJson('/api/company/hospital/departments', [
            'name' => 'Cardiology',
            'code' => 'CARD',
            'is_active' => true,
        ]);

        $create->assertCreated();
        $create->assertJsonPath('data.name', 'Cardiology');
        $create->assertJsonPath('data.code', 'CARD');

        $id = $create->json('data.id');

        $list = $this->authCompany()->getJson('/api/company/hospital/departments');
        $list->assertOk();
        $list->assertJsonFragment(['code' => 'CARD']);

        $show = $this->authCompany()->getJson("/api/company/hospital/departments/{$id}");
        $show->assertOk();
        $show->assertJsonPath('data.id', $id);

        $update = $this->authCompany()->putJson("/api/company/hospital/departments/{$id}", [
            'name' => 'Cardiology & Vascular',
            'code' => 'CARD',
        ]);
        $update->assertOk();
        $update->assertJsonPath('data.name', 'Cardiology & Vascular');

        $delete = $this->authCompany()->deleteJson("/api/company/hospital/departments/{$id}");
        $delete->assertOk();

        $this->authCompany()->getJson("/api/company/hospital/departments/{$id}")->assertNotFound();
    }

    public function test_practitioner_and_visit_type_catalogs_can_be_created(): void
    {
        $this->authCompany()->postJson('/api/company/hospital/practitioners', [
            'name' => 'Dr. House',
            'specialty' => 'Diagnostics',
            'qualification' => 'MD',
            'nmc_no' => 'NMC-1001',
        ])->assertCreated()->assertJsonPath('data.specialty', 'Diagnostics');

        $this->authCompany()->postJson('/api/company/hospital/visit-types', [
            'name' => 'Consultation',
            'slug' => 'consultation',
            'fee_minor' => 50000,
        ])->assertCreated()->assertJsonPath('data.fee_minor', 50000);
    }

    public function test_patient_can_be_registered(): void
    {
        $response = $this->authCompany()->postJson('/api/company/hospital/patients', [
            'patient_no' => 'P-0001',
            'dob' => '1990-05-01',
            'gender' => 'male',
            'blood_group' => 'O+',
            'emergency_contact' => '+977-9800000000',
            'allergies' => 'Penicillin',
            'is_active' => true,
        ]);

        $response->assertCreated();
        $response->assertJsonPath('data.patient_no', 'P-0001');
        $response->assertJsonPath('data.blood_group', 'O+');
        $response->assertJsonPath('data.allergies', 'Penicillin');
    }

    public function test_encounter_workflow_open_add_prescription_and_close(): void
    {
        $patientId = $this->authCompany()->postJson('/api/company/hospital/patients', [
            'patient_no' => 'P-0002',
        ])->json('data.id');

        $practitionerId = $this->authCompany()->postJson('/api/company/hospital/practitioners', [
            'name' => 'Dr. Strange',
        ])->json('data.id');

        $open = $this->authCompany()->postJson('/api/company/hospital/encounters', [
            'patient_id' => $patientId,
            'practitioner_id' => $practitionerId,
            'appointment_id' => 42,
            'type' => 'opd',
            'complaint' => 'Fever and cough',
            'vitals' => ['bp' => '120/80', 'temp_c' => 38.2],
            'fee_minor' => 50000,
        ]);

        $open->assertCreated();
        $open->assertJsonPath('data.status', 'open');
        $open->assertJsonPath('data.type', 'opd');
        $open->assertJsonPath('data.appointment_id', 42);
        $open->assertJsonPath('data.vitals.temp_c', 38.2);

        $encounterId = $open->json('data.id');

        $prescription = $this->authCompany()->postJson("/api/company/hospital/encounters/{$encounterId}/prescriptions", [
            'drug_name' => 'Paracetamol',
            'dosage' => '500mg',
            'frequency' => 'TDS',
            'duration' => '3 days',
            'instructions' => 'After food',
        ]);

        $prescription->assertCreated();
        $prescription->assertJsonPath('data.drug_name', 'Paracetamol');
        $prescription->assertJsonPath('data.encounter_id', $encounterId);

        $close = $this->authCompany()->postJson("/api/company/hospital/encounters/{$encounterId}/close");

        $close->assertOk();
        $close->assertJsonPath('data.status', 'closed');
        $this->assertNotNull($close->json('data.closed_at'));

        $show = $this->authCompany()->getJson("/api/company/hospital/encounters/{$encounterId}");

        $show->assertOk();
        $show->assertJsonCount(1, 'data.prescriptions');
        $show->assertJsonFragment(['drug_name' => 'Paracetamol']);
    }

    public function test_adding_a_prescription_to_a_closed_encounter_is_rejected(): void
    {
        $patientId = $this->authCompany()->postJson('/api/company/hospital/patients', [
            'patient_no' => 'P-0003',
        ])->json('data.id');

        $encounterId = $this->authCompany()->postJson('/api/company/hospital/encounters', [
            'patient_id' => $patientId,
        ])->json('data.id');

        $this->authCompany()->postJson("/api/company/hospital/encounters/{$encounterId}/close")->assertOk();

        $this->authCompany()->postJson("/api/company/hospital/encounters/{$encounterId}/prescriptions", [
            'drug_name' => 'Ibuprofen',
        ])->assertStatus(422);
    }
}
