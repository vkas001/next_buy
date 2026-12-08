<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One ordered level of a leave request's approval chain.
 */
class SchoolAttendanceLeaveApproval extends Model
{
    use CompanyScoped;

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    protected $table = 'school_attendance_leave_approvals';

    protected $fillable = [
        'leave_request_id',
        'level',
        'approver_employee_id',
        'status',
        'decided_by',
        'decided_at',
    ];

    protected $casts = [
        'leave_request_id' => 'integer',
        'level' => 'integer',
        'approver_employee_id' => 'integer',
        'decided_by' => 'integer',
        'decided_at' => 'datetime',
    ];

    public function request(): BelongsTo
    {
        return $this->belongsTo(SchoolAttendanceLeaveRequest::class, 'leave_request_id');
    }
}
