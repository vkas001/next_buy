<?php

declare(strict_types=1);

namespace Ibiz\Modules\IntegrationZkteco\Support;

use Ibiz\Modules\Integrations\Models\IntegrationCommand;
use Ibiz\Modules\Integrations\Models\IntegrationDefinition;
use Ibiz\Modules\Integrations\Models\IntegrationDevice;
use Ibiz\Modules\Integrations\Services\IntegrationDeviceModelCatalog;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Builds and queues ZKTeco `CmdRecord`s. Commands are delivered to the device
 * when it next calls `GET /iclock/getrequest` and acknowledged via
 * `POST /iclock/devicecmd` (protocol §12/§13).
 *
 * Model-specific behaviour: a command is only built when the device's catalog
 * model advertises the capability it needs (`commands`, `biometrics`, ...), so
 * a push-only or fingerprint-only model is never sent an unsupported command.
 */
class ZktecoCommandBuilder
{
    public const DEFINITION_KEY = 'zkteco';

    /** How many times a command is delivered before it is dead-lettered. */
    private const MAX_ATTEMPTS = 5;

    /** Minimum seconds before an unacknowledged command is re-sent. */
    private const RESEND_AFTER_SECONDS = 120;

    public function __construct(
        private readonly ZktecoProtocol $protocol = new ZktecoProtocol,
        private readonly ?IntegrationDeviceModelCatalog $catalog = null,
    ) {}

    /**
     * Effective capabilities for a device: the model's list when it declares
     * one, otherwise the provider definition's list.
     *
     * @return list<string>
     */
    public function capabilitiesFor(IntegrationDevice $device): array
    {
        $catalog = $this->catalog ?? app(IntegrationDeviceModelCatalog::class);
        $model = $catalog->find($device->definition_key, $device->device_model_key);

        if ($model !== null && ! empty($model->capabilities)) {
            return array_values((array) $model->capabilities);
        }

        $definition = IntegrationDefinition::query()
            ->where('key', $device->definition_key)
            ->first();

        return array_values((array) ($definition->capabilities ?? []));
    }

    public function supports(IntegrationDevice $device, string $capability): bool
    {
        return in_array($capability, $this->capabilitiesFor($device), true);
    }

    /**
     * Queue an arbitrary command record.
     *
     * @param  array<string, mixed>  $payload
     */
    public function enqueue(IntegrationDevice $device, string $type, string $description, array $payload = [], ?int $requestedBy = null): IntegrationCommand
    {
        $commandId = $this->nextCommandId($device);

        return IntegrationCommand::create([
            'device_id' => $device->id,
            'type' => $type,
            'payload' => array_merge($payload, [
                'cmd_id' => $commandId,
                'record' => $this->protocol->commandRecord($commandId, $description),
                'description' => $description,
            ]),
            'status' => 'pending',
            'requested_by' => $requestedBy,
        ]);
    }

    /** `DATA UPDATE|DELETE|QUERY <table> <record>`. */
    public function enqueueData(IntegrationDevice $device, string $op, string $table, string $dataRecord, ?int $requestedBy = null): IntegrationCommand
    {
        return $this->enqueue(
            $device,
            'DATA',
            'DATA '.$op.' '.$table.' '.$dataRecord,
            ['op' => $op, 'table' => $table],
            $requestedBy,
        );
    }

    /**
     * Push a user's basic information (`DATA UPDATE USERINFO`).
     *
     * @param  array{reference: string, name?: string, pri?: int, passwd?: string, card?: string, group?: int, tz?: string, verify?: int}  $employee
     */
    public function enqueueUserUpdate(IntegrationDevice $device, array $employee, ?int $requestedBy = null): IntegrationCommand
    {
        $this->assertSupports($device, 'employees', 'employee sync');

        $fields = [
            'PIN='.$employee['reference'],
            'Name='.($employee['name'] ?? ''),
            'Pri='.(string) ($employee['pri'] ?? 0),
            'Passwd='.($employee['passwd'] ?? ''),
            'Card='.($employee['card'] ?? ''),
            'Grp='.(string) ($employee['group'] ?? 1),
            'TZ='.($employee['tz'] ?? '0000000000000000'),
            'Verify='.(string) ($employee['verify'] ?? 0),
        ];

        return $this->enqueueData($device, 'UPDATE', 'USERINFO', implode(ZktecoProtocol::HT, $fields), $requestedBy);
    }

    public function enqueueFingerprintTemplate(IntegrationDevice $device, string $reference, int $fingerIndex, string $base64Template, int $valid = 1, ?int $requestedBy = null): IntegrationCommand
    {
        $this->assertSupports($device, 'biometrics', 'fingerprint enrolment');

        $fields = [
            'PIN='.$reference,
            'FID='.(string) $fingerIndex,
            'Size='.(string) strlen($base64Template),
            'Valid='.(string) $valid,
            'TMP='.$base64Template,
        ];

        return $this->enqueueData($device, 'UPDATE', 'FINGERTMP', implode(ZktecoProtocol::HT, $fields), $requestedBy);
    }

    public function enqueueFaceTemplate(IntegrationDevice $device, string $reference, int $faceIndex, string $base64Template, int $valid = 1, ?int $requestedBy = null): IntegrationCommand
    {
        $this->assertSupports($device, 'biometrics', 'face enrolment');

        $fields = [
            'PIN='.$reference,
            'FID='.(string) $faceIndex,
            'Valid='.(string) $valid,
            'Size='.(string) strlen($base64Template),
            'TMP='.$base64Template,
        ];

        return $this->enqueueData($device, 'UPDATE', 'FACE', implode(ZktecoProtocol::HT, $fields), $requestedBy);
    }

    /**
     * Unified-template issue (`DATA UPDATE BIODATA`) — used for models that
     * speak the hybrid-identification protocol.
     *
     * @param  array{reference: string, no: int, index: int, type: int, major_ver: string, minor_ver: string, format: int, template: string}  $template
     */
    public function enqueueBioData(IntegrationDevice $device, array $template, ?int $requestedBy = null): IntegrationCommand
    {
        $this->assertSupports($device, 'biometrics', 'unified-template enrolment');

        $fields = [
            'Pin='.$template['reference'],
            'No='.(string) $template['no'],
            'Index='.(string) $template['index'],
            'Valid=1',
            'Duress=0',
            'Type='.(string) $template['type'],
            'MajorVer='.$template['major_ver'],
            'MinorVer='.$template['minor_ver'],
            'Format='.(string) $template['format'],
            'Tmp='.$template['template'],
        ];

        return $this->enqueueData($device, 'UPDATE', 'BIODATA', implode(ZktecoProtocol::HT, $fields), $requestedBy);
    }

    public function enqueueQueryAttendance(IntegrationDevice $device, string $startTime, string $endTime, ?int $requestedBy = null): IntegrationCommand
    {
        $this->assertSupports($device, 'pull', 'pull');

        $record = 'StartTime='.$startTime.ZktecoProtocol::HT.'EndTime='.$endTime;

        return $this->enqueueData($device, 'QUERY', 'ATTLOG', $record, $requestedBy);
    }

    /** Remote enrolment (`ENROLL_FP` / `ENROLL_MF` / `ENROLL_BIO`). */
    public function enqueueEnroll(IntegrationDevice $device, string $kind, array $params, ?int $requestedBy = null): IntegrationCommand
    {
        $kind = strtoupper($kind);

        if (! in_array($kind, ['ENROLL_FP', 'ENROLL_MF', 'ENROLL_BIO'], true)) {
            throw new InvalidArgumentException("Unsupported enrolment command [{$kind}].");
        }

        $this->assertSupports($device, 'commands', 'remote enrolment');

        $pairs = [];

        foreach ($params as $key => $value) {
            $pairs[] = $key.'='.$value;
        }

        return $this->enqueue($device, $kind, $kind.' '.implode(ZktecoProtocol::HT, $pairs), $params, $requestedBy);
    }

    public function enqueueReboot(IntegrationDevice $device, ?int $requestedBy = null): IntegrationCommand
    {
        $this->assertSupports($device, 'commands', 'reboot');

        return $this->enqueue($device, 'REBOOT', 'REBOOT', [], $requestedBy);
    }

    public function enqueueClearLog(IntegrationDevice $device, ?int $requestedBy = null): IntegrationCommand
    {
        $this->assertSupports($device, 'commands', 'clear log');

        return $this->enqueue($device, 'CLEAR_LOG', 'CLEAR LOG', [], $requestedBy);
    }

    /**
     * Pending/in-flight commands to hand to the device on its next poll.
     * Commands that have exhausted their attempts are never re-sent.
     *
     * @return Collection<int, IntegrationCommand>
     */
    public function deliverable(IntegrationDevice $device, int $limit = 20): Collection
    {
        $this->failExhausted($device);

        return IntegrationCommand::query()
            ->where('device_id', $device->id)
            ->where('status', 'pending')
            ->orWhere(function ($query) use ($device): void {
                $query->where('device_id', $device->id)
                    ->where('status', 'sent')
                    ->where('sent_at', '<=', now()->subSeconds(self::RESEND_AFTER_SECONDS))
                    ->where('attempts', '<', self::MAX_ATTEMPTS);
            })
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    /** Mark commands that have hit the attempt ceiling as failed (dead-letter). */
    private function failExhausted(IntegrationDevice $device): void
    {
        IntegrationCommand::query()
            ->where('device_id', $device->id)
            ->whereIn('status', ['pending', 'sent'])
            ->where('attempts', '>=', self::MAX_ATTEMPTS)
            ->update([
                'status' => 'failed',
                'last_error' => 'No acknowledgement after '.self::MAX_ATTEMPTS.' attempts.',
                'updated_at' => now(),
            ]);
    }

    public function describePending(IntegrationDevice $device, int $limit = 20): ?string
    {
        $commands = $this->deliverable($device, $limit);

        if ($commands->isEmpty()) {
            return null;
        }

        $records = [];

        foreach ($commands as $command) {
            $records[] = (string) ($command->payload['record'] ?? '');

            $command->forceFill([
                'status' => 'sent',
                'sent_at' => now(),
                'attempts' => ($command->attempts ?? 0) + 1,
            ])->save();
        }

        return implode(ZktecoProtocol::LF, array_filter($records));
    }

    /** Acknowledge a command reply by its echoed `ID`. */
    public function acknowledge(IntegrationDevice $device, string $commandId, int $returnCode): bool
    {
        $command = IntegrationCommand::query()
            ->where('device_id', $device->id)
            ->where('payload->cmd_id', $commandId)
            ->first();

        if ($command === null) {
            return false;
        }

        $command->forceFill([
            'status' => $returnCode === 0 ? 'acked' : 'failed',
            'acked_at' => now(),
            'last_error' => $returnCode === 0 ? null : 'Return='.$returnCode,
        ])->save();

        return true;
    }

    private function assertSupports(IntegrationDevice $device, string $capability, string $action): void
    {
        if (! $this->supports($device, $capability)) {
            throw new InvalidArgumentException(
                "The selected device model does not support {$action}.",
            );
        }
    }

    private function nextCommandId(IntegrationDevice $device): string
    {
        // Alphanumeric and <= 16 characters (protocol §12); random so it does
        // not grow with the device id.
        return 'c'.bin2hex(random_bytes(6));
    }
}
