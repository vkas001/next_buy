<?php

declare(strict_types=1);

namespace Ibiz\Modules\IntegrationZkteco\Provider;

use Carbon\CarbonImmutable;
use Ibiz\Modules\Integrations\Contracts\IntegrationProvider;
use Ibiz\Modules\Integrations\Contracts\ProbesConnection;
use Ibiz\Modules\Integrations\Contracts\PullsAttendance;
use Ibiz\Modules\Integrations\Contracts\PushesAttendance;
use Ibiz\Modules\Integrations\Contracts\ReportsHealth;
use Ibiz\Modules\Integrations\Contracts\SendsCommands;
use Ibiz\Modules\Integrations\Contracts\SyncsBiometrics;
use Ibiz\Modules\Integrations\Contracts\SyncsEmployees;
use Ibiz\Modules\Integrations\Data\AttendancePunch;
use Ibiz\Modules\Integrations\Data\BiometricRecord;
use Ibiz\Modules\Integrations\Models\IntegrationBiometric;
use Ibiz\Modules\Integrations\Models\IntegrationBiometricSync;
use Ibiz\Modules\Integrations\Models\IntegrationDevice;
use Ibiz\Modules\Integrations\Models\IntegrationDeviceUser;
use Ibiz\Modules\Integrations\Models\IntegrationSyncRun;
use Ibiz\Modules\Integrations\Services\IntegrationConsumerRegistry;
use Ibiz\Modules\IntegrationZkteco\Enums\ZktecoBiometricType;
use Ibiz\Modules\IntegrationZkteco\Support\ZktecoCommandBuilder;
use Ibiz\Modules\IntegrationZkteco\Support\ZktecoProtocol;
use InvalidArgumentException;

/**
 * ZKTeco PUSH (iclock) provider. Implements every capability the plan lists for
 * the brand (push, pull, employees, biometrics, commands, health, probe). The
 * HTTP device protocol itself is served by ZktecoIclockController; this class
 * owns the outbound side (commands, pull, sync) and the capability metadata.
 */
class ZktecoProvider implements IntegrationProvider, ProbesConnection, PullsAttendance, PushesAttendance, ReportsHealth, SendsCommands, SyncsBiometrics, SyncsEmployees
{
    public const DEFINITION_KEY = 'zkteco';

    public function __construct(
        private readonly ZktecoCommandBuilder $commands,
        private readonly ZktecoProtocol $protocol = new ZktecoProtocol,
    ) {}

    public function validateConfig(array $config): array
    {
        $normalized = [];

        if (isset($config['comm_key'])) {
            $normalized['comm_key'] = (string) $config['comm_key'];
        }

        if (isset($config['realtime'])) {
            $normalized['realtime'] = (int) $config['realtime'] === 1 ? 1 : 0;
        }

        if (isset($config['trans_interval'])) {
            $normalized['trans_interval'] = max(0, (int) $config['trans_interval']);
        }

        return $normalized;
    }

    /**
     * Canonical (already-normalized) push rows — the ZKTeco controller builds
     * punches directly from the iclock payload, so this handles the signed
     * generic path only.
     *
     * @param  array<string, mixed>  $payload
     * @return list<AttendancePunch>
     */
    public function normalizePush(IntegrationDevice $device, array $payload): array
    {
        $rows = $payload['punches'] ?? [];

        if (! is_array($rows)) {
            return [];
        }

        $punches = [];

        foreach ($rows as $row) {
            if (! is_array($row) || ! isset($row['punched_at'])) {
                continue;
            }

            $punches[] = new AttendancePunch(
                deviceId: (int) $device->id,
                externalPunchId: isset($row['external_punch_id']) ? (string) $row['external_punch_id'] : null,
                employeeReference: isset($row['employee_reference']) ? (string) $row['employee_reference'] : null,
                punchedAt: CarbonImmutable::parse((string) $row['punched_at']),
                direction: (string) ($row['direction'] ?? 'unknown'),
                source: 'device',
            );
        }

        return $punches;
    }

    /**
     * ZKTeco pull is command-driven: the server queues `DATA QUERY ATTLOG` and
     * the device uploads the records via the normal push pipeline. This returns
     * no punches synchronously — the query command carries the watermark.
     *
     * @return list<AttendancePunch>
     */
    public function pull(IntegrationDevice $device, ?string $cursor = null): array
    {
        $start = $cursor !== null && $cursor !== ''
            ? $cursor
            : now()->subDays(7)->format('Y-m-d H:i:s');

        $this->commands->enqueueQueryAttendance($device, $start, now()->format('Y-m-d H:i:s'));

        IntegrationSyncRun::create([
            'device_id' => $device->id,
            'direction' => 'pull',
            'status' => 'pending',
            'stats' => ['mode' => 'command', 'start' => $start],
            'started_at' => now(),
        ]);

        return [];
    }

    /**
     * @param  list<array{employee_id: int, reference: string, name?: string}>  $employees
     * @return array{synced: int, failed: int}
     */
    public function syncEmployees(IntegrationDevice $device, array $employees): array
    {
        $synced = 0;
        $failed = 0;

        foreach ($employees as $employee) {
            try {
                $reference = $employee['reference'];

                $this->commands->enqueueUserUpdate($device, [
                    'reference' => $reference,
                    'name' => $employee['name'] ?? '',
                ]);

                IntegrationDeviceUser::updateOrCreate(
                    ['device_id' => $device->id, 'device_user_ref' => $reference],
                    [
                        'employee_id' => $employee['employee_id'],
                        'status' => 'active',
                        'synced_at' => now(),
                    ],
                );

                $synced++;
            } catch (\Throwable) {
                $failed++;
            }
        }

        IntegrationSyncRun::create([
            'device_id' => $device->id,
            'direction' => 'push_employees',
            'status' => 'done',
            'stats' => ['synced' => $synced, 'failed' => $failed],
            'started_at' => now(),
            'finished_at' => now(),
        ]);

        return ['synced' => $synced, 'failed' => $failed];
    }

    /**
     * @return array{synced: int, failed: int, re_enrol_required: int}
     */
    public function syncBiometric(IntegrationDevice $device, BiometricRecord $record): array
    {
        $reference = $this->referenceFor($record->employeeId) ?? (string) $record->employeeId;

        $biometric = IntegrationBiometric::updateOrCreate(
            [
                'employee_id' => $record->employeeId,
                'modality' => $record->modality,
                'finger_index' => $record->fingerIndex,
                'definition_key' => $record->definitionKey !== '' ? $record->definitionKey : $device->definition_key,
            ],
            [
                'template_format' => $record->templateFormat,
                'template_encrypted' => $record->template,
                'quality' => $record->quality,
                'status' => 'active',
                'enrolled_at' => now(),
            ],
        );

        $sync = IntegrationBiometricSync::firstOrCreate(
            ['biometric_id' => $biometric->id, 'device_id' => $device->id],
            ['status' => 'pending'],
        );

        try {
            $this->enqueueTemplate($device, $record, $reference);

            $sync->forceFill([
                'status' => 'synced',
                'attempts' => ($sync->attempts ?? 0) + 1,
                'synced_at' => now(),
                'last_error' => null,
            ])->save();

            return ['synced' => 1, 'failed' => 0, 're_enrol_required' => 0];
        } catch (InvalidArgumentException $e) {
            $sync->forceFill([
                'status' => 're_enrol_required',
                'attempts' => ($sync->attempts ?? 0) + 1,
                'last_error' => $e->getMessage(),
            ])->save();

            return ['synced' => 0, 'failed' => 0, 're_enrol_required' => 1];
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{accepted: bool, reference?: string}
     */
    public function sendCommand(IntegrationDevice $device, string $type, array $payload = []): array
    {
        $command = match ($type) {
            'reboot' => $this->commands->enqueueReboot($device),
            'clear-log', 'clear_log' => $this->commands->enqueueClearLog($device),
            'query-attendance', 'pull' => $this->commands->enqueueQueryAttendance(
                $device,
                (string) ($payload['start_time'] ?? now()->subDays(7)->format('Y-m-d H:i:s')),
                (string) ($payload['end_time'] ?? now()->format('Y-m-d H:i:s')),
            ),
            'enroll-fp', 'enroll_fp' => $this->commands->enqueueEnroll($device, 'ENROLL_FP', $payload),
            'enroll-bio', 'enroll_bio' => $this->commands->enqueueEnroll($device, 'ENROLL_BIO', $payload),
            default => throw new InvalidArgumentException("Unsupported ZKTeco command [{$type}]."),
        };

        return ['accepted' => true, 'reference' => (string) $command->payload['cmd_id']];
    }

    public function health(IntegrationDevice $device): array
    {
        $seen = $device->last_seen_at;
        $online = $seen !== null && $seen->gt(now()->subMinutes(15));

        return [
            'status' => $online ? 'online' : 'offline',
            'detail' => ['last_seen_at' => $seen?->toIso8601String()],
        ];
    }

    public function probe(IntegrationDevice $device): array
    {
        $seen = $device->last_seen_at;
        $ok = $seen !== null && $seen->gt(now()->subMinutes(15));

        return [
            'ok' => $ok,
            'message' => $ok ? 'Device checked in recently.' : 'No recent check-in from this device.',
            'detail' => [
                'last_seen_at' => $seen?->toIso8601String(),
                'model' => $device->device_model_key,
            ],
        ];
    }

    private function enqueueTemplate(IntegrationDevice $device, BiometricRecord $record, string $reference): void
    {
        match ($record->modality) {
            'fingerprint' => $this->commands->enqueueFingerprintTemplate(
                $device,
                $reference,
                (int) ($record->fingerIndex ?? 0),
                $record->template,
            ),
            'face' => $this->commands->enqueueFaceTemplate(
                $device,
                $reference,
                (int) ($record->fingerIndex ?? 0),
                $record->template,
            ),
            default => $this->commands->enqueueBioData($device, [
                'reference' => $reference,
                'no' => (int) ($record->fingerIndex ?? 0),
                'index' => 0,
                'type' => ZktecoBiometricType::Common->value,
                'major_ver' => '0',
                'minor_ver' => '0',
                'format' => 0,
                'template' => $record->template,
            ]),
        };
    }

    private function referenceFor(int $employeeId): ?string
    {
        return app(IntegrationConsumerRegistry::class)
            ->employeeDirectory()
            ?->referenceFor($employeeId);
    }
}
