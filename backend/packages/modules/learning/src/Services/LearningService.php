<?php

declare(strict_types=1);

namespace Ibiz\Modules\Learning\Services;

use Ibiz\Modules\Learning\Models\LearnAssessment;
use Ibiz\Modules\Learning\Models\LearnCertification;
use Ibiz\Modules\Learning\Models\LearnCourse;
use Ibiz\Modules\Learning\Models\LearnEnrollment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Learning engine (plan §16 H11): enrollment progress and the assessment ->
 * certificate path. Every write runs inside a company-connection transaction so
 * a pass never leaves the assessment and its certificate out of step.
 */
class LearningService
{
    /**
     * Record an assessment score. At or above `passing_score` the attempt is
     * passed and a certification is auto-issued (once) from the course's
     * validity window; a linked enrollment is marked completed on a pass.
     *
     * @return array{assessment: LearnAssessment, certification: ?LearnCertification}
     */
    public function recordResult(LearnAssessment $assessment, int $score): array
    {
        if ($score < 0 || $score > (int) $assessment->max_score) {
            throw ValidationException::withMessages([
                'score' => ["The score must be between 0 and {$assessment->max_score}."],
            ]);
        }

        if ($assessment->status === LearnAssessment::STATUS_PASSED && $assessment->certification_id) {
            return [
                'assessment' => $assessment,
                'certification' => LearnCertification::query()->find($assessment->certification_id),
            ];
        }

        return DB::connection('company')->transaction(function () use ($assessment, $score): array {
            $passed = $score >= (int) $assessment->passing_score;

            $assessment->score = $score;
            $assessment->taken_at = now();
            $assessment->status = $passed
                ? LearnAssessment::STATUS_PASSED
                : LearnAssessment::STATUS_FAILED;

            $certification = null;

            if ($passed) {
                $certification = $this->issueCertification($assessment);
                $assessment->certification_id = $certification->id;
            }

            $assessment->save();

            if ($passed && $assessment->enrollment_id) {
                $enrollment = LearnEnrollment::query()->find($assessment->enrollment_id);

                if ($enrollment && ! $enrollment->isCompleted()) {
                    $this->updateProgress($enrollment, 100);
                }
            }

            return ['assessment' => $assessment->refresh(), 'certification' => $certification];
        });
    }

    /**
     * Set an enrollment's progress (0..100), moving it to in_progress on first
     * activity and completed at 100. A dropped enrollment cannot be advanced.
     */
    public function updateProgress(LearnEnrollment $enrollment, int $percent): LearnEnrollment
    {
        if ($enrollment->status === LearnEnrollment::STATUS_DROPPED) {
            throw ValidationException::withMessages([
                'status' => ['A dropped enrollment cannot be updated.'],
            ]);
        }

        $percent = max(0, min(100, $percent));

        $enrollment->progress_percent = $percent;

        if ($percent > 0 && $enrollment->started_at === null) {
            $enrollment->started_at = now();
        }

        if ($percent >= 100) {
            $enrollment->status = LearnEnrollment::STATUS_COMPLETED;
            $enrollment->completed_at = now();
        } elseif ($percent > 0) {
            $enrollment->status = LearnEnrollment::STATUS_IN_PROGRESS;
        }

        $enrollment->save();

        return $enrollment->refresh();
    }

    /**
     * Renew a certification: stamp `renewed_on`, reactivate it and push the
     * expiry out (explicit date, else another 12 months).
     */
    public function renewCertification(LearnCertification $certification, ?string $expiresOn = null): LearnCertification
    {
        $certification->renewed_on = now()->toDateString();
        $certification->expires_on = $expiresOn
            ? Carbon::parse($expiresOn)
            : ($certification->expires_on ?? now())->addMonths(12);
        $certification->status = LearnCertification::STATUS_ACTIVE;
        $certification->renewal_required = true;

        $certification->save();

        return $certification->refresh();
    }

    /**
     * Issue a certification for a passed assessment, deriving expiry from the
     * course's `validity_months` and assigning a human certificate number.
     */
    private function issueCertification(LearnAssessment $assessment): LearnCertification
    {
        $course = $assessment->course_id
            ? LearnCourse::query()->find($assessment->course_id)
            : null;

        $issuedOn = now();
        $validityMonths = $course?->validity_months;

        $certification = LearnCertification::query()->create([
            'hrm_employee_id' => $assessment->hrm_employee_id,
            'course_id' => $course?->id,
            'title' => $course ? $course->title.' Certificate' : $assessment->title.' Certificate',
            'issued_on' => $issuedOn->toDateString(),
            'expires_on' => $validityMonths ? $issuedOn->copy()->addMonths((int) $validityMonths)->toDateString() : null,
            'renewal_required' => $validityMonths !== null,
            'status' => LearnCertification::STATUS_ACTIVE,
        ]);

        $certification->certificate_no = sprintf('CERT-%s-%05d', $issuedOn->format('Y'), $certification->id);
        $certification->save();

        return $certification;
    }
}
