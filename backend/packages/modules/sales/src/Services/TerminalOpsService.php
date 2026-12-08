<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Services;

use App\Models\Tenant\Terminal\Terminal;
use App\Models\Tenant\Terminal\TerminalHeartbeatLog;
use App\Models\Tenant\Terminal\TerminalPrintJob;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * POS terminal client surface: heartbeat + the print-job queue.
 *
 * Poll is claim-based (queued → printing) so two pollers never print the same
 * job; a stalled `printing` job is re-claimable after a short lease. Queueing
 * is idempotent by `idempotency_key` (R31).
 */
class TerminalOpsService
{
    /** How long a claimed job may stay in `printing` before it is reclaimable. */
    private const CLAIM_LEASE_SECONDS = 120;

    /**
     * @param  array<string, mixed>  $data
     */
    public function heartbeat(Terminal $terminal, array $data): TerminalHeartbeatLog
    {
        $terminal->forceFill([
            'last_heartbeat_at' => now(),
            'status' => $data['status'] ?? 'active',
            'ip_address' => $data['ip_address'] ?? $terminal->ip_address,
        ])->save();

        return TerminalHeartbeatLog::query()->create([
            'terminal_id' => $terminal->id,
            'status' => (string) ($data['status'] ?? 'active'),
            'cpu_usage' => $data['cpu_usage'] ?? null,
            'memory_usage' => $data['memory_usage'] ?? null,
            'disk_usage' => $data['disk_usage'] ?? null,
            'battery_level' => $data['battery_level'] ?? null,
            'ip_address' => $data['ip_address'] ?? null,
            'additional_data' => $data['additional_data'] ?? null,
            'logged_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function queuePrint(Terminal $terminal, array $data): TerminalPrintJob
    {
        $key = $data['idempotency_key'] ?? null;

        if ($key !== null) {
            $existing = TerminalPrintJob::query()->where('idempotency_key', $key)->first();
            if ($existing) {
                return $existing;
            }
        }

        return TerminalPrintJob::query()->create([
            'terminal_id' => $terminal->id,
            'job_type' => (string) $data['job_type'],
            'idempotency_key' => $key,
            'content' => (string) ($data['content'] ?? ''),
            'status' => 'queued',
            'priority' => (int) ($data['priority'] ?? 0),
            'queued_at' => now(),
            'created_by' => auth()->id(),
        ]);
    }

    /**
     * Claim queued (or stale-printing) jobs for a terminal, marking them
     * `printing`. Returns the claimed jobs in print order.
     */
    public function claim(Terminal $terminal, int $limit = 10): Collection
    {
        return DB::transaction(function () use ($terminal, $limit): Collection {
            $staleBefore = Carbon::now()->subSeconds(self::CLAIM_LEASE_SECONDS);

            $jobs = TerminalPrintJob::query()
                ->where('terminal_id', $terminal->id)
                ->where(function ($q) use ($staleBefore): void {
                    $q->where('status', 'queued')
                        ->orWhere(fn ($q2) => $q2->where('status', 'printing')->where('updated_at', '<', $staleBefore));
                })
                ->orderByDesc('priority')
                ->orderBy('id')
                ->limit($limit)
                ->lockForUpdate()
                ->get();

            foreach ($jobs as $job) {
                $job->forceFill([
                    'status' => 'printing',
                    'attempts' => (int) $job->attempts + 1,
                ])->save();
            }

            return $jobs;
        });
    }

    public function complete(TerminalPrintJob $job, ?int $pages = null): TerminalPrintJob
    {
        $job->forceFill([
            'status' => 'printed',
            'pages' => $pages ?? $job->pages,
            'printed_at' => now(),
            'error_message' => null,
        ])->save();

        return $job;
    }

    public function fail(TerminalPrintJob $job, string $error): TerminalPrintJob
    {
        $job->forceFill([
            'status' => 'failed',
            'failed_at' => now(),
            'error_message' => $error,
        ])->save();

        return $job;
    }
}
