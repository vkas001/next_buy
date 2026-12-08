<?php

declare(strict_types=1);

namespace Ibiz\Modules\Learning\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Employee x skill x level matrix row (plan §16 H11).
 * `hrm_employee_id` is a soft reference to `hrm_employees`.
 */
class LearnSkillMatrix extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    public const MIN_LEVEL = 1;

    public const MAX_LEVEL = 5;

    protected $table = 'learn_skill_matrix';

    protected $fillable = [
        'hrm_employee_id',
        'skill',
        'level',
        'assessed_on',
        'notes',
        'is_active',
    ];

    protected $attributes = [
        'level' => self::MIN_LEVEL,
        'is_active' => true,
    ];

    protected $casts = [
        'hrm_employee_id' => 'integer',
        'level' => 'integer',
        'assessed_on' => 'date',
        'is_active' => 'boolean',
    ];
}
