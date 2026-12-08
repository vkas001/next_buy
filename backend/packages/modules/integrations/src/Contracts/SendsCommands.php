<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Contracts;

use Ibiz\Modules\Integrations\Models\IntegrationDevice;

/**
 * Send device commands (set time, reboot, clear logs, …). Roadmap.
 */
interface SendsCommands
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array{accepted: bool, reference?: string}
     */
    public function sendCommand(IntegrationDevice $device, string $type, array $payload = []): array;
}
