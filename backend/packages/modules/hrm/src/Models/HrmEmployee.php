<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hrm\Models;

use App\Traits\CompanyScoped;
use Ibiz\Modules\Hrm\Enums\EmploymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * The HR employee record (plan §3.3). Its own entity, not a login: the
 * optional 1:1 link to a company-DB user lives in `user_id` (nullable,
 * unique-when-set) and is created by the separate "invite / link login"
 * action — an employee need never log in.
 */
class HrmEmployee extends Model
{
    use CompanyScoped, SoftDeletes;

    protected $table = 'hrm_employees';

    protected $fillable = [
        'employee_code',
        'user_id',
        'first_name',
        'last_name',
        'gender',
        'date_of_birth',
        'date_of_birth_bs',
        'marital_status',
        'blood_group',
        'work_email',
        'personal_email',
        'phone',
        'alternate_phone',
        'address_permanent',
        'address_temporary',
        'city',
        'state',
        'country',
        'postal_code',
        'department_id',
        'designation_id',
        'grade_id',
        'employment_type_id',
        'primary_branch_id',
        'reporting_manager_id',
        'cost_centre_id',
        'joined_on',
        'joined_on_bs',
        'confirmed_on',
        'exited_on',
        'exited_on_bs',
        'status',
        'pan_number',
        'ssf_number',
        'citizenship_number',
        'national_id',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'date_of_birth' => 'date',
        'joined_on' => 'date',
        'confirmed_on' => 'date',
        'exited_on' => 'date',
        'status' => EmploymentStatus::class,
        'user_id' => 'integer',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(HrmDepartment::class, 'department_id');
    }

    public function designation(): BelongsTo
    {
        return $this->belongsTo(HrmDesignation::class, 'designation_id');
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(HrmGrade::class, 'grade_id');
    }

    public function employmentType(): BelongsTo
    {
        return $this->belongsTo(HrmEmploymentType::class, 'employment_type_id');
    }

    public function reportingManager(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reporting_manager_id');
    }

    public function costCentre(): BelongsTo
    {
        return $this->belongsTo(HrmCostCentre::class, 'cost_centre_id');
    }

    public function directReports(): HasMany
    {
        return $this->hasMany(self::class, 'reporting_manager_id');
    }

    public function hasLogin(): bool
    {
        return $this->user_id !== null;
    }

    public function isTerminated(): bool
    {
        return $this->status === EmploymentStatus::Terminated;
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.($this->last_name ?? ''));
    }
}
