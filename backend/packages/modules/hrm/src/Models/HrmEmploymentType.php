<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hrm\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An employment type (permanent, contract, probation, part-time, daily-wage).
 * Eligibility flags drive leave and payroll inclusion.
 */
class HrmEmploymentType extends Model
{
    use CompanyScoped, SoftDeletes;

    protected $table = 'hrm_employment_types';

    protected $fillable = [
        'name',
        'code',
        'is_paid',
        'leave_eligible',
        'payroll_eligible',
        'is_active',
    ];

    protected $casts = [
        'is_paid' => 'boolean',
        'leave_eligible' => 'boolean',
        'payroll_eligible' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function employees(): HasMany
    {
        return $this->hasMany(HrmEmployee::class, 'employment_type_id');
    }
}
