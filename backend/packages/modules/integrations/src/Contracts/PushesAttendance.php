<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Contracts;

use Ibiz\Modules\Integrations\Data\AttendancePunch;
use Ibiz\Modules\Integrations\Models\IntegrationDevice;

/**
 * Device → server push. Providers that receive data implement this to translate
 * their payload shape into normalized punches. The generic HTTP webhook uses
 * the canonical payload and can rely on the default pipeline mapping.
 */
interface PushesAttendance
{
    /**
     * @param  array<string, mixed>  $payload
     * @return list<AttendancePunch>
     */
    public function normalizePush(IntegrationDevice $device, array $payload): array;
}
