<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Contracts\Consumers;

/**
 * Resolves the HR employee behind a device reference (implemented by HRM).
 */
interface EmployeeDirectory
{
    /** Resolve an employee id from a device-side reference (employee code, user id). */
    public function resolveEmployeeId(string $reference): ?int;

    /** The reference a device should use for the given employee (usually the employee code). */
    public function referenceFor(int $employeeId): ?string;
}
