<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Providers\GenericWebhook;

use Ibiz\Modules\Integrations\Contracts\IntegrationProvider;
use Ibiz\Modules\Integrations\Contracts\ProbesConnection;
use Ibiz\Modules\Integrations\Contracts\ReportsHealth;
use Ibiz\Modules\Integrations\Models\IntegrationDevice;

/**
 * The provider-agnostic reference provider (plan §11): any device or gateway
 * that can POST signed canonical JSON uses this. It carries no brand protocol.
 */
class GenericWebhookProvider implements IntegrationProvider, ProbesConnection, ReportsHealth
{
    public function validateConfig(array $config): array
    {
        return $config;
    }

    public function probe(IntegrationDevice $device): array
    {
        // A webhook device has no outbound channel to test; reachability is
        // proven by a recent heartbeat/ingest instead.
        $ok = $device->last_seen_at !== null;

        return [
            'ok' => $ok,
            'message' => $ok ? 'Device has reported recently.' : 'No heartbeat received yet.',
            'detail' => ['last_seen_at' => $device->last_seen_at?->toIso8601String()],
        ];
    }

    public function health(IntegrationDevice $device): array
    {
        $seen = $device->last_seen_at;

        return [
            'status' => $seen !== null && $seen->gt(now()->subMinutes(15)) ? 'online' : 'offline',
            'detail' => ['last_seen_at' => $seen?->toIso8601String()],
        ];
    }
}
