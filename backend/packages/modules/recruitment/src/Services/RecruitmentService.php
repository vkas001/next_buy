<?php

declare(strict_types=1);

namespace Ibiz\Modules\Recruitment\Services;

use Ibiz\Modules\Recruitment\Models\RecApplicant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Recruitment pipeline engine (plan §16 H9).
 *
 * Hiring converts an applicant into an HR employee through a **soft
 * reference**: `rec_applicants.hrm_employee_id` points at the `hrm_employees`
 * row (created by the HRM module) without importing HRM models — HRM is a
 * declared dependency, not a coupled class graph. When the caller already
 * knows the employee (e.g. HR created it from the hire action) it is linked
 * here; otherwise the applicant is simply marked hired.
 */
class RecruitmentService
{
    /**
     * Mark an applicant hired and link the HR employee they became (optional).
     */
    public function hire(RecApplicant $applicant, ?int $hrmEmployeeId = null): RecApplicant
    {
        if ($applicant->stage === RecApplicant::STAGE_HIRED) {
            throw ValidationException::withMessages([
                'stage' => ['The applicant is already hired.'],
            ]);
        }

        if (in_array($applicant->stage, [RecApplicant::STAGE_REJECTED, RecApplicant::STAGE_WITHDRAWN], true)) {
            throw ValidationException::withMessages([
                'stage' => ['A rejected or withdrawn applicant cannot be hired.'],
            ]);
        }

        return DB::connection('company')->transaction(function () use ($applicant, $hrmEmployeeId): RecApplicant {
            $applicant->stage = RecApplicant::STAGE_HIRED;
            $applicant->hired_at = now();

            if ($hrmEmployeeId !== null) {
                $applicant->hrm_employee_id = $hrmEmployeeId;
            }

            $applicant->save();

            return $applicant->refresh();
        });
    }

    /**
     * Move an applicant to the terminal `rejected` stage.
     */
    public function reject(RecApplicant $applicant): RecApplicant
    {
        if ($applicant->isHired()) {
            throw ValidationException::withMessages([
                'stage' => ['A hired applicant cannot be rejected.'],
            ]);
        }

        $applicant->stage = RecApplicant::STAGE_REJECTED;
        $applicant->save();

        return $applicant->refresh();
    }
}
