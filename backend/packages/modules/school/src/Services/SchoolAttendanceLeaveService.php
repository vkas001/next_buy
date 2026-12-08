<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Services;

use Ibiz\Modules\School\Models\SchoolAttendance;
use Ibiz\Modules\School\Models\SchoolAttendanceLeaveApproval;
use Ibiz\Modules\School\Models\SchoolAttendanceLeaveRequest;
use Ibiz\Modules\School\Models\SchoolHoliday;
use Ibiz\Modules\School\Models\SchoolStudent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Leave/excuse workflow. A request may carry an ordered approval chain; it is
 * approved only once every level passes (a rejection settles it as rejected).
 * On approval the covered working days are recorded as `leave` so they are
 * never counted absent.
 */
class SchoolAttendanceLeaveService
{
    /**
     * @param  array<int, int|string>  $approverEmployeeIds
     */
    public function create(array $data, array $approverEmployeeIds = []): SchoolAttendanceLeaveRequest
    {
        return DB::connection('company')->transaction(function () use ($data, $approverEmployeeIds): SchoolAttendanceLeaveRequest {
            $request = SchoolAttendanceLeaveRequest::query()->create([
                'student_id' => (int) $data['student_id'],
                'from_date' => (string) $data['from_date'],
                'to_date' => (string) $data['to_date'],
                'reason' => $data['reason'] ?? null,
                'status' => SchoolAttendanceLeaveRequest::STATUS_PENDING,
            ]);

            foreach (array_values($approverEmployeeIds) as $index => $employeeId) {
                SchoolAttendanceLeaveApproval::query()->create([
                    'leave_request_id' => $request->id,
                    'level' => $index + 1,
                    'approver_employee_id' => $employeeId !== null ? (int) $employeeId : null,
                    'status' => SchoolAttendanceLeaveApproval::STATUS_PENDING,
                ]);
            }

            return $request->load('approvals');
        });
    }

    /**
     * Decide the next pending level (or the request directly when there is no
     * chain). Approval of the final level applies the leave to attendance.
     */
    public function decide(SchoolAttendanceLeaveRequest $request, string $decision, ?int $decidedBy): SchoolAttendanceLeaveRequest
    {
        return DB::connection('company')->transaction(function () use ($request, $decision, $decidedBy): SchoolAttendanceLeaveRequest {
            if ($request->status !== SchoolAttendanceLeaveRequest::STATUS_PENDING) {
                throw ValidationException::withMessages([
                    'status' => ['This leave request has already been decided.'],
                ]);
            }

            $approvals = $request->approvals()->orderBy('level')->get();
            $status = $decision === SchoolAttendanceLeaveRequest::STATUS_APPROVED
                ? SchoolAttendanceLeaveRequest::STATUS_APPROVED
                : SchoolAttendanceLeaveRequest::STATUS_REJECTED;

            if ($approvals->isNotEmpty()) {
                $pending = $approvals->firstWhere('status', SchoolAttendanceLeaveApproval::STATUS_PENDING);

                if ($pending === null) {
                    throw ValidationException::withMessages([
                        'status' => ['No pending approval level remains.'],
                    ]);
                }

                $pending->update([
                    'status' => $status,
                    'decided_by' => $decidedBy,
                    'decided_at' => Carbon::now(),
                ]);
            }

            $stillPending = $request->approvals()
                ->where('status', SchoolAttendanceLeaveApproval::STATUS_PENDING)
                ->exists();

            if ($status === SchoolAttendanceLeaveRequest::STATUS_REJECTED) {
                return $this->settle($request, SchoolAttendanceLeaveRequest::STATUS_REJECTED, $decidedBy, applyLeave: false);
            }

            if ($stillPending) {
                return $request->refresh()->load('approvals');
            }

            return $this->settle($request, SchoolAttendanceLeaveRequest::STATUS_APPROVED, $decidedBy, applyLeave: true);
        });
    }

    private function settle(SchoolAttendanceLeaveRequest $request, string $status, ?int $decidedBy, bool $applyLeave): SchoolAttendanceLeaveRequest
    {
        $request->update([
            'status' => $status,
            'decided_by' => $decidedBy,
            'decided_at' => Carbon::now(),
        ]);

        if ($applyLeave) {
            $this->applyLeave($request);
        }

        return $request->refresh()->load('approvals');
    }

    /**
     * Mark the covered dates as `leave` for the student, skipping non-working
     * days in the holiday calendar.
     */
    private function applyLeave(SchoolAttendanceLeaveRequest $request): void
    {
        $studentId = (int) $request->student_id;
        $sectionId = SchoolAttendance::query()->where('student_id', $studentId)->value('section_id')
            ?? SchoolStudent::query()->whereKey($studentId)->value('section_id');

        $date = Carbon::parse($request->from_date);
        $end = Carbon::parse($request->to_date);

        while ($date->lte($end)) {
            $iso = $date->toDateString();
            $isNonWorkingHoliday = SchoolHoliday::query()
                ->where('date', $iso)
                ->where('is_working_day', false)
                ->exists();

            if (! $isNonWorkingHoliday) {
                SchoolAttendance::query()->updateOrCreate(
                    ['student_id' => $studentId, 'date' => $iso],
                    ['section_id' => $sectionId, 'status' => SchoolAttendance::STATUS_LEAVE, 'remarks' => 'Approved leave'],
                );
            }

            $date->addDay();
        }
    }
}
