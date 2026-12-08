<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hrm\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A job title, optionally tied to a grade and a department.
 */
class HrmDesignation extends Model
{
    use CompanyScoped, SoftDeletes;

    protected $table = 'hrm_designations';

    protected $fillable = [
        'title',
        'code',
        'grade_id',
        'department_id',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function grade(): BelongsTo
    {
        return $this->belongsTo(HrmGrade::class, 'grade_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(HrmDepartment::class, 'department_id');
    }

    public function employees(): HasMany
    {
        return $this->hasMany(HrmEmployee::class, 'designation_id');
    }
}
