<?php

declare(strict_types=1);

namespace Tests\Feature\Integrations;

use Ibiz\Modules\Integrations\Contracts\Consumers\AttendancePunchSink;
use Ibiz\Modules\Integrations\Data\AttendancePunch;
use Ibiz\Modules\Integrations\Services\IntegrationConsumerRegistry;
use Tests\TenantTestCase;

/**
 * Host-bound, device-authenticated attendance ingest — the integration seam
 * (plan §3.3, §6.4).
 */
class IntegrationIngestApiTest extends TenantTestCase
{
    use InteractsWithIntegrationsCompany;

    private const HOST = 'device.example.test';

    private const SECRET = 'test-device-secret-0123456789';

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

    public function test_signed_push_reaches_the_registered_sink(): void
    {
        $device = $this->createDevice($this->company->id, self::SECRET);
        $sink = new CapturingPunchSink;
        app(IntegrationConsumerRegistry::class)->registerAttendancePunchSink($sink);

        $response = $this->postSignedDevice(self::HOST, $device, self::SECRET, $this->payload('p-1', 'EMP-1'));

        $response->assertOk()->assertJsonPath('accepted', 1);

        $this->assertCount(1, $sink->punches);
        $this->assertSame('EMP-1', $sink->punches[0]->employeeReference);
        $this->assertSame((int) $device->id, $sink->punches[0]->deviceId);

        $this->assertDatabaseHas('integration_ingest_logs', [
            'external_punch_id' => 'p-1',
            'status' => 'accepted',
        ], 'company');
    }

    public function test_replayed_punch_is_duplicate_and_dispatched_once(): void
    {
        $device = $this->createDevice($this->company->id, self::SECRET);
        $sink = new CapturingPunchSink;
        app(IntegrationConsumerRegistry::class)->registerAttendancePunchSink($sink);

        $payload = $this->payload('p-1', 'EMP-1');

        $this->postSignedDevice(self::HOST, $device, self::SECRET, $payload)
            ->assertOk()
            ->assertJsonPath('accepted', 1);

        $this->postSignedDevice(self::HOST, $device, self::SECRET, $payload)
            ->assertOk()
            ->assertJsonPath('duplicate', 1);

        $this->assertCount(1, $sink->punches);
    }

    public function test_punch_without_a_consumer_is_logged_unrouted(): void
    {
        $device = $this->createDevice($this->company->id, self::SECRET);

        $this->postSignedDevice(self::HOST, $device, self::SECRET, $this->payload('p-2', 'EMP-2'))
            ->assertOk()
            ->assertJsonPath('accepted', 1);

        $this->assertDatabaseHas('integration_ingest_logs', [
            'external_punch_id' => 'p-2',
            'status' => 'unrouted',
            'reason' => 'no_consumer',
        ], 'company');
    }

    public function test_unknown_host_returns_a_neutral_404(): void
    {
        $device = $this->createDevice($this->company->id, self::SECRET);

        $this->postSignedDevice('unknown.example.test', $device, self::SECRET, $this->payload('p-3', 'EMP-3'))
            ->assertStatus(404)
            ->assertJsonPath('message', 'workspace unavailable');
    }

    public function test_bad_signature_is_rejected(): void
    {
        $device = $this->createDevice($this->company->id, self::SECRET);

        $this->postSignedDevice(self::HOST, $device, 'the-wrong-secret', $this->payload('p-4', 'EMP-4'))
            ->assertStatus(401);
    }

    public function test_unregistered_device_is_rejected(): void
    {
        $device = $this->createDevice($this->company->id, self::SECRET);

        // Sign a batch but claim an unknown device id — no auto-create.
        $this->postSignedDevice(self::HOST, $device, self::SECRET, $this->payload('p-5', 'EMP-5'), deviceId: 999999)
            ->assertStatus(401);
    }

    public function test_duplicate_punches_within_one_batch_are_deduped(): void
    {
        $device = $this->createDevice($this->company->id, self::SECRET);
        $sink = new CapturingPunchSink;
        app(IntegrationConsumerRegistry::class)->registerAttendancePunchSink($sink);

        $punch = [
            'external_punch_id' => 'dup-in-batch',
            'employee_reference' => 'EMP-9',
            'punched_at' => now()->toIso8601String(),
            'direction' => 'in',
        ];

        $this->postSignedDevice(self::HOST, $device, self::SECRET, ['punches' => [$punch, $punch]])
            ->assertOk()
            ->assertJsonPath('accepted', 1)
            ->assertJsonPath('duplicate', 1);

        $this->assertCount(1, $sink->punches);
    }

    /**
     * @return array{punches: list<array<string, string>>}
     */
    private function payload(string $externalPunchId, string $reference): array
    {
        return [
            'punches' => [[
                'external_punch_id' => $externalPunchId,
                'employee_reference' => $reference,
                'punched_at' => now()->toIso8601String(),
                'direction' => 'in',
            ]],
        ];
    }
}

/**
 * Captures punches dispatched by the pipeline for assertions.
 */
class CapturingPunchSink implements AttendancePunchSink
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
