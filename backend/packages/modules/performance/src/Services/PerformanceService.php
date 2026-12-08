<?php

declare(strict_types=1);

namespace Ibiz\Modules\Performance\Services;

use Ibiz\Modules\Performance\Models\PerfFeedback;
use Ibiz\Modules\Performance\Models\PerfIncrementMapping;
use Ibiz\Modules\Performance\Models\PerfReview;
use Ibiz\Modules\Performance\Models\PerfReviewCycle;
use Ibiz\Modules\Performance\Models\PerfReviewCycleParticipant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Performance management engine (plan §16 H10).
 *
 * Owns the review-cycle lifecycle, participant enrolment, review submission,
 * the PIP lifecycle and the appraisal->increment matrix lookup. It records an
 * increment **recommendation** on a review as data only — it never posts to the
 * ledger, never writes money, and never touches payroll.
 */
class PerformanceService
{
    /**
     * Close an open (or draft) cycle; idempotent for an already-closed cycle.
     */
    public function closeCycle(PerfReviewCycle $cycle): PerfReviewCycle
    {
        if ($cycle->isClosed()) {
            return $cycle;
        }

        return DB::connection('company')->transaction(function () use ($cycle): PerfReviewCycle {
            $cycle->status = PerfReviewCycle::STATUS_CLOSED;
            $cycle->closed_at = now();
            $cycle->save();

            return $cycle->refresh();
        });
    }

    /**
     * Enrol a participant (reviewee + reviewer + review type) in a cycle.
     *
     * @param  array<string, mixed>  $data
     */
    public function addParticipant(PerfReviewCycle $cycle, array $data): PerfReviewCycleParticipant
    {
        if ($cycle->isClosed()) {
            throw ValidationException::withMessages([
                'cycle_id' => ['Participants cannot be added to a closed cycle.'],
            ]);
        }

        $reviewerId = isset($data['reviewer_employee_id']) && $data['reviewer_employee_id'] !== null
            ? (int) $data['reviewer_employee_id']
            : null;

        $reviewType = (string) ($data['review_type'] ?? PerfReviewCycleParticipant::TYPE_MANAGER);

        $exists = PerfReviewCycleParticipant::query()
            ->where('cycle_id', $cycle->id)
            ->where('employee_id', (int) $data['employee_id'])
            ->where('reviewer_employee_id', $reviewerId)
            ->where('review_type', $reviewType)
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'employee_id' => ['This participant is already enrolled in the cycle.'],
            ]);
        }

        return DB::connection('company')->transaction(fn (): PerfReviewCycleParticipant => PerfReviewCycleParticipant::query()->create([
            'cycle_id' => $cycle->id,
            'employee_id' => (int) $data['employee_id'],
            'reviewer_employee_id' => $reviewerId,
            'review_type' => $reviewType,
            'status' => PerfReviewCycleParticipant::STATUS_PENDING,
        ]));
    }

    /**
     * Submit a review: stamps `submitted_at`, flips status and advances the
     * linked participant to `submitted`.
     */
    public function submitReview(PerfReview $review): PerfReview
    {
        if ($review->isSubmitted()) {
            throw ValidationException::withMessages([
                'status' => ['The review has already been submitted.'],
            ]);
        }

        return DB::connection('company')->transaction(function () use ($review): PerfReview {
            $review->status = PerfReview::STATUS_SUBMITTED;
            $review->submitted_at = now();
            $review->save();

            if ($review->participant_id) {
                PerfReviewCycleParticipant::query()
                    ->whereKey($review->participant_id)
                    ->update(['status' => PerfReviewCycleParticipant::STATUS_SUBMITTED, 'updated_at' => now()]);
            }

            return $review->refresh();
        });
    }

    /**
     * Close an open PIP row (no-op when already closed).
     */
    public function closePip(PerfFeedback $feedback): PerfFeedback
    {
        if (! $feedback->is_pip) {
            throw ValidationException::withMessages([
                'is_pip' => ['This feedback record is not a performance improvement plan.'],
            ]);
        }

        if ($feedback->pip_status === PerfFeedback::PIP_CLOSED) {
            return $feedback;
        }

        $feedback->pip_status = PerfFeedback::PIP_CLOSED;
        $feedback->save();

        return $feedback->refresh();
    }

    /**
     * Resolve the increment band for a score, or null when no active band covers it.
     */
    public function resolveIncrement(float $score): ?PerfIncrementMapping
    {
        return PerfIncrementMapping::query()
            ->where('is_active', true)
            ->where('min_score', '<=', $score)
            ->where('max_score', '>=', $score)
            ->orderBy('min_score')
            ->first();
    }

    /**
     * Stamp the matching increment recommendation on a review (data record only;
     * no payroll effect). Fails when the review has no score or no band applies.
     */
    public function recommendIncrement(PerfReview $review): PerfReview
    {
        if ($review->score === null) {
            throw ValidationException::withMessages([
                'score' => ['A score is required before an increment can be recommended.'],
            ]);
        }

        $band = $this->resolveIncrement((float) $review->score);

        if (! $band) {
            throw ValidationException::withMessages([
                'score' => ['No increment band covers this score.'],
            ]);
        }

        $review->increment_percent = $band->increment_percent;
        $review->increment_amount_minor = $band->increment_amount_minor;
        $review->save();

        return $review->refresh();
    }
}
