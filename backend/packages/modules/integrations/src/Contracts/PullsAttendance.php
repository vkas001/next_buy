<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Contracts;

use Ibiz\Modules\Integrations\Data\AttendancePunch;
use Ibiz\Modules\Integrations\Models\IntegrationDevice;

/**
 * Server → device poll. Implemented by providers that fetch records since a
 * cursor (roadmap: ZKTeco/Hikvision pull).
 */
interface PullsAttendance
{
    /**
     * @return list<AttendancePunch>
     */
    public function pull(IntegrationDevice $device, ?string $cursor = null): array;
}
