<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Contracts;

use Ibiz\Modules\Integrations\Models\IntegrationDevice;

/**
 * Test a device connection / verify credentials (used by the "test connection"
 * and credential "verify" actions). Providers that cannot probe do not
 * implement this and the UI shows "not supported".
 */
interface ProbesConnection
{
    /**
     * @return array{ok: bool, message?: string, detail?: array<string, mixed>}
     */
    public function probe(IntegrationDevice $device): array;
}
