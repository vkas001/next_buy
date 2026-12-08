<?php

declare(strict_types=1);

namespace Ibiz\Modules\Recruitment\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A job requisition with an approval lifecycle (plan §16 H9).
 */
class RecJobRequisition extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PENDING_APPROVAL = 'pending_approval';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CLOSED = 'closed';

    /** @var array<int, string> */
    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_PENDING_APPROVAL,
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
        self::STATUS_CLOSED,
    ];

    protected $table = 'rec_job_requisitions';

    protected $fillable = [
        'requisition_no',
        'title',
        'department_id',
        'designation_id',
        'employment_type_id',
        'position_count',
        'location',
        'description',
        'status',
        'requested_by',
        'approved_by',
        'approved_at',
        'is_active',
    ];

    protected $attributes = [
        'status' => self::STATUS_DRAFT,
        'position_count' => 1,
        'is_active' => true,
    ];

    protected $casts = [
        'department_id' => 'integer',
        'designation_id' => 'integer',
        'employment_type_id' => 'integer',
        'position_count' => 'integer',
        'approved_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    public function postings(): HasMany
    {
        return $this->hasMany(RecJobPosting::class, 'requisition_id');
    }

    public function applicants(): HasMany
    {
        return $this->hasMany(RecApplicant::class, 'requisition_id');
    }
}
