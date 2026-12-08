<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Contracts;

use Ibiz\Modules\Integrations\Models\IntegrationDevice;

/**
 * Heartbeat / device status probe.
 */
interface ReportsHealth
{
    /**
     * @return array{status: string, latency_ms?: int, detail?: array<string, mixed>}
     */
    public function health(IntegrationDevice $device): array;
}
