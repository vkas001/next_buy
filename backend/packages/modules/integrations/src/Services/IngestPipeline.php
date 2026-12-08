<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Services;

use Ibiz\Modules\Integrations\Data\AttendancePunch;
use Ibiz\Modules\Integrations\Data\IngestItemResult;
use Ibiz\Modules\Integrations\Enums\IngestStatus;
use Ibiz\Modules\Integrations\Models\IntegrationDevice;
use Ibiz\Modules\Integrations\Models\IntegrationIngestLog;

/**
 * The heart of inbound ingest: dedupe → dispatch to the registered consumer →
 * append the ingest log.
 *
 * Idempotency is enforced two ways: repeated punches inside the same batch are
 * dropped via an in-memory set, and persisted duplicates are excluded by a
 * unique `(device_id, payload_hash)` index — the batch is inserted with
 * `insertOrIgnore`, so a concurrent replay can never create a second log row.
 * Duplicate punches are recorded as `duplicate` and never dispatched twice.
 */
class IngestPipeline
{
    public function __construct(private readonly IntegrationConsumerRegistry $consumers) {}

    /**
     * @param  list<AttendancePunch>  $punches
     * @return list<IngestItemResult>
     */
    public function ingest(IntegrationDevice $device, array $punches): array
    {
        $results = [];
        $seen = [];
        $candidates = [];

        foreach ($punches as $punch) {
            $hash = $punch->rawHash ?? $this->hash($device, $punch);

            if (isset($seen[$hash])) {
                $results[] = new IngestItemResult($punch->externalPunchId, IngestStatus::Duplicate->value, 'duplicate');

                continue;
            }

            $seen[$hash] = true;
            $candidates[] = ['punch' => $punch, 'hash' => $hash];
        }

        if ($candidates === []) {
            return $results;
        }

        $existing = IntegrationIngestLog::query()
            ->where('device_id', $device->id)
            ->whereIn('payload_hash', array_column($candidates, 'hash'))
            ->pluck('payload_hash')
            ->all();
        $existing = array_flip($existing);

        $sink = $this->consumers->attendancePunchSink();
        $status = $sink !== null ? IngestStatus::Accepted : IngestStatus::Unrouted;
        $reason = $sink === null ? 'no_consumer' : null;
        $now = now();
        $dispatch = [];

        foreach ($candidates as $candidate) {
            if (isset($existing[$candidate['hash']])) {
                $results[] = new IngestItemResult($candidate['punch']->externalPunchId, IngestStatus::Duplicate->value, 'duplicate');

                continue;
            }

            // `insertOrIgnore` against the unique (device_id, payload_hash) index
            // is the atomic arbiter: a concurrent identical request inserts 0
            // rows, so only the request that actually claimed the row dispatches
            // to the sink — no double delivery on replay.
            $inserted = IntegrationIngestLog::query()->insertOrIgnore([[
                'device_id' => $device->id,
                'definition_key' => $device->definition_key,
                'external_punch_id' => $candidate['punch']->externalPunchId,
                'employee_reference' => $candidate['punch']->employeeReference,
                'payload_hash' => $candidate['hash'],
                'received_at' => $now,
                'status' => $status->value,
                'reason' => $reason,
                'payload' => json_encode([
                    'punched_at' => $candidate['punch']->punchedAt->toIso8601String(),
                    'direction' => $candidate['punch']->direction,
                    'source' => $candidate['punch']->source,
                ]),
                'created_at' => $now,
                'updated_at' => $now,
            ]]);

            if ($inserted === 0) {
                $results[] = new IngestItemResult($candidate['punch']->externalPunchId, IngestStatus::Duplicate->value, 'duplicate');

                continue;
            }

            $results[] = new IngestItemResult($candidate['punch']->externalPunchId, IngestStatus::Accepted->value);
            $dispatch[] = $candidate['punch'];
        }

        if ($sink !== null && $dispatch !== []) {
            $sink->ingest($dispatch);
        }

        return $results;
    }

    private function hash(IntegrationDevice $device, AttendancePunch $punch): string
    {
        return hash('sha256', implode('|', [
            (string) $device->id,
            (string) $punch->externalPunchId,
            (string) $punch->employeeReference,
            $punch->punchedAt->toIso8601String(),
            $punch->direction,
        ]));
    }
}
