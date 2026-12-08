<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Contracts\Consumers;

/**
 * Resolves the biometric subject (an HR employee in v1) and records consent
 * (implemented by HRM).
 */
interface BiometricSubjectDirectory
{
    /** @return array{employee_id: int, name: string}|null */
    public function resolveSubject(int $employeeId): ?array;

    /** Record the subject's consent to biometric enrolment. */
    public function recordConsent(int $employeeId): void;
}
