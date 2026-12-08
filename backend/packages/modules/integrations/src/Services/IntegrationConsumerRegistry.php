<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Services;

use Ibiz\Modules\Integrations\Contracts\Consumers\AttendancePunchSink;
use Ibiz\Modules\Integrations\Contracts\Consumers\BiometricSubjectDirectory;
use Ibiz\Modules\Integrations\Contracts\Consumers\EmployeeDirectory;

/**
 * Holds the consumer bindings registered by domain modules (HRM first). A
 * missing sink means punches are logged as `unrouted`, never dropped.
 */
class IntegrationConsumerRegistry
{
    private ?AttendancePunchSink $attendanceSink = null;

    private ?EmployeeDirectory $employeeDirectory = null;

    private ?BiometricSubjectDirectory $biometricDirectory = null;

    public function registerAttendancePunchSink(AttendancePunchSink $sink): void
    {
        $this->attendanceSink = $sink;
    }

    public function attendancePunchSink(): ?AttendancePunchSink
    {
        return $this->attendanceSink;
    }

    public function registerEmployeeDirectory(EmployeeDirectory $directory): void
    {
        $this->employeeDirectory = $directory;
    }

    public function employeeDirectory(): ?EmployeeDirectory
    {
        return $this->employeeDirectory;
    }

    public function registerBiometricSubjectDirectory(BiometricSubjectDirectory $directory): void
    {
        $this->biometricDirectory = $directory;
    }

    public function biometricSubjectDirectory(): ?BiometricSubjectDirectory
    {
        return $this->biometricDirectory;
    }
}
