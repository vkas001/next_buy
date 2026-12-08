<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Contracts;

use Ibiz\Modules\Integrations\Models\IntegrationDevice;

/**
 * Push the employee directory to a device (roadmap).
 */
interface SyncsEmployees
{
    /**
     * @param  list<array{employee_id: int, reference: string, name?: string}>  $employees
     * @return array{synced: int, failed: int}
     */
    public function syncEmployees(IntegrationDevice $device, array $employees): array;
}
