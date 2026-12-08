<?php

declare(strict_types=1);

namespace Tests\Feature\Integrations;

use Tests\TenantTestCase;

/**
 * Management API for the per-company device registry.
 */
class IntegrationDeviceApiTest extends TenantTestCase
{
    use InteractsWithIntegrationsCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installIntegrationsModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_an_admin_can_register_a_device_and_the_secret_is_shown_once(): void
    {
        $response = $this->authCompany()->postJson('/api/company/integrations/devices', [
            'definition_key' => 'generic_webhook',
            'name' => 'Gate Device',
            'external_id' => 'gate-1',
            'mode' => 'push',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.definition_key', 'generic_webhook')
            ->assertJsonPath('data.mode', 'push');

        $secret = $response->json('device_secret');
        $this->assertIsString($secret);
        $this->assertNotEmpty($secret);

        $deviceId = (int) $response->json('data.id');
        $this->assertDatabaseHas('integration_devices', ['id' => $deviceId], 'company');

        $show = $this->authCompany()->getJson("/api/company/integrations/devices/{$deviceId}");
        $show->assertOk();
        $show->assertJsonPath('data.id', $deviceId);

        // The secret is never serialized after creation.
        $this->assertArrayNotHasKey('device_secret', $show->json());
        $this->assertArrayNotHasKey('secret_encrypted', $show->json('data'));
    }

    public function test_registering_a_device_rejects_a_mode_the_provider_cannot_do(): void
    {
        // generic_webhook advertises push/health/probe, not pull.
        $this->authCompany()->postJson('/api/company/integrations/devices', [
            'definition_key' => 'generic_webhook',
            'name' => 'Pull Device',
            'external_id' => 'pull-1',
            'mode' => 'pull',
        ])->assertStatus(422);
    }

    public function test_device_registry_requires_permission(): void
    {
        [$token] = $this->createUserWithRole($this->managerRole, 'no_perms');

        $this->withCompanyToken($token)
            ->getJson('/api/company/integrations/devices')
            ->assertStatus(403);
    }

    public function test_rotating_a_key_returns_a_fresh_secret(): void
    {
        $created = $this->authCompany()->postJson('/api/company/integrations/devices', [
            'definition_key' => 'generic_webhook',
            'name' => 'Rotate Device',
            'external_id' => 'rotate-1',
        ]);

        $deviceId = (int) $created->json('data.id');
        $first = $created->json('device_secret');

        $rotated = $this->authCompany()->postJson("/api/company/integrations/devices/{$deviceId}/rotate-key");
        $rotated->assertOk();

        $this->assertNotSame($first, $rotated->json('device_secret'));
        $this->assertNotEmpty($rotated->json('device_secret'));
    }

    public function test_providers_endpoint_marks_the_reference_provider_as_registered(): void
    {
        $this->authCompany()->getJson('/api/company/integrations/providers')
            ->assertOk()
            ->assertJsonPath('data.0.provider_registered', true);
    }

    public function test_device_registration_accepts_a_branch_id_validated_against_the_company_database(): void
    {
        $branchId = $this->createBranch($this->company->id, 'Kathmandu Branch');

        $response = $this->authCompany()->postJson('/api/company/integrations/devices', [
            'definition_key' => 'generic_webhook',
            'name' => 'Branch Device',
            'external_id' => 'branch-1',
            'branch_id' => $branchId,
        ]);

        $response->assertCreated()->assertJsonPath('data.branch_id', $branchId);
    }

    public function test_duplicate_external_id_is_a_validation_error(): void
    {
        $payload = [
            'definition_key' => 'generic_webhook',
            'name' => 'First Device',
            'external_id' => 'dup-1',
        ];

        $this->authCompany()->postJson('/api/company/integrations/devices', $payload)->assertCreated();

        $this->authCompany()->postJson('/api/company/integrations/devices', array_merge($payload, [
            'name' => 'Second Device',
        ]))->assertStatus(422)->assertJsonValidationErrors('external_id');
    }
}
