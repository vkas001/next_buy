<?php

declare(strict_types=1);

namespace Tests\Feature\Integrations;

use Ibiz\Modules\Integrations\Contracts\Consumers\AttendancePunchSink;
use Ibiz\Modules\Integrations\Data\AttendancePunch;
use Ibiz\Modules\Integrations\Data\BiometricRecord;
use Ibiz\Modules\Integrations\Models\IntegrationDevice;
use Ibiz\Modules\Integrations\Services\IntegrationConsumerRegistry;
use Ibiz\Modules\Integrations\Services\IntegrationProviderResolver;
use Ibiz\Modules\IntegrationZkteco\Provider\ZktecoProvider;
use Tests\TenantTestCase;

/**
 * ZKTeco PUSH (iclock) device protocol end to end: handshake key issuance,
 * attendance push into the shared ingest pipeline, device authentication, the
 * device-model catalog, and model-specific capability gating.
 */
class ZktecoIclockTest extends TenantTestCase
{
    use InteractsWithIntegrationsCompany;

    private const HOST = 'zkteco.example.test';

    private const SN = 'ZK-TEST-0001';

    protected function setUp(): void
    {
        parent::setUp();

        $this->installIntegrationsModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);
        $this->registerCompanyDomain(self::HOST);
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_handshake_returns_get_option_and_issues_a_device_key(): void
    {
        $this->createDevice($this->company->id, 'secret', [
            'definition_key' => 'zkteco',
            'device_model_key' => 'f18',
            'external_id' => self::SN,
            'serial_number' => self::SN,
        ]);

        $response = $this->get('http://'.self::HOST.'/iclock/cdata?SN='.self::SN.'&options=all&pushver=2.2.14');

        $response->assertOk();
        $body = $response->getContent();

        $this->assertStringStartsWith('GET OPTION FROM: '.self::SN, $body);
        $this->assertMatchesRegularExpression('/^KEY=.+$/m', $body);

        $device = $this->onCompany($this->company->id, fn () => IntegrationDevice::query()
            ->where('external_id', self::SN)
            ->first());

        $this->assertNotNull($device);
        $this->assertNotEmpty($device->secret_encrypted);
        $this->assertSame(substr((string) $device->secret_encrypted, 0, 8), $device->key_prefix);
        $this->assertArrayHasKey('bound_at', (array) $device->config);
        // The key is never stored in the client-serialized config blob.
        $this->assertArrayNotHasKey('server_comm_key', (array) $device->config);
    }

    public function test_attendance_push_reaches_the_registered_sink(): void
    {
        $device = $this->createDevice($this->company->id, 'secret', [
            'definition_key' => 'zkteco',
            'device_model_key' => 'f18',
            'external_id' => self::SN,
        ]);

        $sink = new CapturingZktecoSink;
        app(IntegrationConsumerRegistry::class)->registerAttendancePunchSink($sink);

        // Bootstrap the key, then push with it.
        $handshake = $this->get('http://'.self::HOST.'/iclock/cdata?SN='.self::SN.'&options=all');
        preg_match('/^KEY=(.+)$/m', $handshake->getContent(), $matches);
        $key = trim($matches[1] ?? '');

        $this->assertNotSame('', $key);

        $body = "1452\t2015-07-30 15:16:28\t0\t1\n1452\t2015-07-30 18:30:00\t1\t1";

        $response = $this->call(
            'POST',
            'http://'.self::HOST.'/iclock/cdata?SN='.self::SN.'&table=ATTLOG&key='.$key,
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'text/plain'],
            $body,
        );

        $response->assertOk();
        $this->assertStringContainsString('OK: 2', $response->getContent());

        $this->assertCount(2, $sink->punches);
        $this->assertSame('1452', $sink->punches[0]->employeeReference);
        $this->assertSame((int) $device->id, $sink->punches[0]->deviceId);

        $this->assertDatabaseHas('integration_ingest_logs', [
            'device_id' => $device->id,
            'employee_reference' => '1452',
            'status' => 'accepted',
        ], 'company');
    }

    public function test_operation_log_user_record_creates_a_device_user_mapping(): void
    {
        $this->createDevice($this->company->id, 'secret', [
            'definition_key' => 'zkteco',
            'device_model_key' => 'f18',
            'external_id' => self::SN,
        ]);

        $handshake = $this->get('http://'.self::HOST.'/iclock/cdata?SN='.self::SN.'&options=all');
        preg_match('/^KEY=(.+)$/m', $handshake->getContent(), $matches);
        $key = trim($matches[1] ?? '');

        // Real wire: the tag is separated from the first field by a space.
        $body = 'USER PIN=1452'.chr(9).'Name=Alice'.chr(9).'Pri=0';

        $response = $this->call(
            'POST',
            'http://'.self::HOST.'/iclock/cdata?SN='.self::SN.'&table=OPERLOG&key='.$key,
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'text/plain'],
            $body,
        );

        $response->assertOk();
        $this->assertStringContainsString('OK: 1', $response->getContent());

        $this->assertDatabaseHas('integration_device_users', [
            'device_user_ref' => '1452',
        ], 'company');
    }

    public function test_a_device_from_another_provider_cannot_authenticate_to_iclock(): void
    {
        // A webhook device with the same external_id must not pass the ZKTeco gate.
        $this->createDevice($this->company->id, 'secret', [
            'definition_key' => 'generic_webhook',
            'external_id' => self::SN,
        ]);

        $this->get('http://'.self::HOST.'/iclock/cdata?SN='.self::SN.'&options=all')
            ->assertStatus(401);
    }

    public function test_unknown_serial_number_is_rejected(): void
    {
        $this->get('http://'.self::HOST.'/iclock/cdata?SN=UNKNOWN-SN&options=all')
            ->assertStatus(401);
    }

    public function test_a_wrong_device_key_is_rejected_after_bootstrap(): void
    {
        $this->createDevice($this->company->id, 'secret', [
            'definition_key' => 'zkteco',
            'device_model_key' => 'f18',
            'external_id' => self::SN,
        ]);

        $this->get('http://'.self::HOST.'/iclock/cdata?SN='.self::SN.'&options=all')->assertOk();

        $this->get('http://'.self::HOST.'/iclock/getrequest?SN='.self::SN.'&key=the-wrong-key')
            ->assertStatus(401);
    }

    public function test_device_model_catalog_lists_zkteco_models(): void
    {
        $this->authCompany()
            ->getJson('/api/company/integrations/device-models?definition_key=zkteco')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonFragment(['key' => 'f18'])
            ->assertJsonFragment(['key' => 'speedface_v5l']);
    }

    public function test_registering_a_device_stores_the_selected_model(): void
    {
        $response = $this->authCompany()->postJson('/api/company/integrations/devices', [
            'definition_key' => 'zkteco',
            'name' => 'Reception Terminal',
            'external_id' => 'ZK-REG-1',
            'device_model_key' => 'f18',
            'mode' => 'push',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.device_model_key', 'f18')
            ->assertJsonPath('data.device_model.name', 'F18');

        $this->assertDatabaseHas('integration_devices', [
            'external_id' => 'ZK-REG-1',
            'device_model_key' => 'f18',
        ], 'company');
    }

    public function test_an_unknown_device_model_is_a_validation_error(): void
    {
        $this->authCompany()->postJson('/api/company/integrations/devices', [
            'definition_key' => 'zkteco',
            'name' => 'Bogus Terminal',
            'external_id' => 'ZK-REG-2',
            'device_model_key' => 'not-a-real-model',
        ])->assertStatus(422)->assertJsonValidationErrors('device_model_key');
    }

    public function test_biometric_sync_is_rejected_by_a_model_without_biometric_support(): void
    {
        // F18 advertises no biometrics capability — the command must not be built.
        $device = $this->createDevice($this->company->id, 'secret', [
            'definition_key' => 'zkteco',
            'device_model_key' => 'f18',
            'external_id' => 'ZK-BIO-1',
        ]);

        $result = $this->onCompany($this->company->id, function () use ($device): array {
            $provider = app(IntegrationProviderResolver::class)->resolve('zkteco');
            $this->assertInstanceOf(ZktecoProvider::class, $provider);

            return $provider->syncBiometric($device, new BiometricRecord(
                employeeId: 42,
                modality: 'fingerprint',
                templateFormat: 'zk',
                template: 'BASE64TEMPLATE',
            ));
        });

        $this->assertSame(1, $result['re_enrol_required']);
        $this->assertSame(0, $result['synced']);
    }
}

/**
 * Captures ZKTeco punches dispatched by the pipeline for assertions.
 */
class CapturingZktecoSink implements AttendancePunchSink
{
    /** @var list<AttendancePunch> */
    public array $punches = [];

    public function ingest(array $punches): int
    {
        foreach ($punches as $punch) {
            $this->punches[] = $punch;
        }

        return count($punches);
    }
}
