<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Contracts\Consumers;

use Ibiz\Modules\Integrations\Data\AttendancePunch;

/**
 * A domain consumer of normalized attendance punches. HRM implements and
 * registers this (plan §10).
 */
interface AttendancePunchSink
{
    /**
     * Persist the given punches (already deduped by the pipeline).
     *
     * @param  list<AttendancePunch>  $punches
     * @return int number of punches handled
     */
    public function ingest(array $punches): int;
}
