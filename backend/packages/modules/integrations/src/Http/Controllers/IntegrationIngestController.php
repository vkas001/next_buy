<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Http\Controllers;

use Carbon\CarbonImmutable;
use Ibiz\Modules\Integrations\Data\AttendancePunch;
use Ibiz\Modules\Integrations\Data\IngestBatchResult;
use Ibiz\Modules\Integrations\Enums\IngestStatus;
use Ibiz\Modules\Integrations\Http\Requests\IngestAttendanceRequest;
use Ibiz\Modules\Integrations\Models\IntegrationDevice;
use Ibiz\Modules\Integrations\Models\IntegrationDeviceHealth;
use Ibiz\Modules\Integrations\Services\IngestPipeline;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Inbound device endpoints. Reached only after ResolveIntegrationHost (company
 * from the bound host) and VerifyDeviceSignature (device HMAC) have passed.
 */
class IntegrationIngestController extends Controller
{
    public function attendance(IngestAttendanceRequest $request, IngestPipeline $pipeline): JsonResponse
    {
        /** @var IntegrationDevice $device */
        $device = $request->attributes->get('integration_device');

        $punches = array_map(static function (array $row) use ($device): AttendancePunch {
            return new AttendancePunch(
                deviceId: (int) $device->id,
                externalPunchId: $row['external_punch_id'] ?? null,
                employeeReference: $row['employee_reference'] ?? null,
                punchedAt: CarbonImmutable::parse($row['punched_at']),
                direction: $row['direction'] ?? 'unknown',
                source: 'device',
            );
        }, $request->validated('punches'));

        $batch = new IngestBatchResult($pipeline->ingest($device, array_values($punches)));

        return response()->json([
            'success' => true,
            'accepted' => $batch->countByStatus(IngestStatus::Accepted->value),
            'duplicate' => $batch->countByStatus(IngestStatus::Duplicate->value),
            'rejected' => $batch->countByStatus(IngestStatus::Rejected->value),
            'items' => $batch->toArray(),
        ]);
    }

    public function heartbeat(Request $request): JsonResponse
    {
        /** @var IntegrationDevice $device */
        $device = $request->attributes->get('integration_device');

        $device->forceFill(['last_seen_at' => now()])->save();

        IntegrationDeviceHealth::create([
            'device_id' => $device->id,
            'checked_at' => now(),
            'status' => 'online',
        ]);

        return response()->json(['success' => true]);
    }
}
