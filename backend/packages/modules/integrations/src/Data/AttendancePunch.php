<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Data;

use Carbon\CarbonImmutable;

/**
 * A normalized attendance punch handed to consumers (HRM's AttendancePunchSink).
 */
final readonly class AttendancePunch
{
    public function __construct(
        public ?int $deviceId,
        public ?string $externalPunchId,
        public ?string $employeeReference,
        public CarbonImmutable $punchedAt,
        public string $direction = 'unknown',
        public string $source = 'device',
        public ?string $rawHash = null,
    ) {}
}
