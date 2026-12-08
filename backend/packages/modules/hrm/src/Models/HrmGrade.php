<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hrm\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A grade / level, optionally carrying a pay band (minor units).
 */
class HrmGrade extends Model
{
    use CompanyScoped, SoftDeletes;

    protected $table = 'hrm_grades';

    protected $fillable = [
        'name',
        'level',
        'min_minor',
        'max_minor',
        'is_active',
    ];

    protected $casts = [
        'level' => 'integer',
        'min_minor' => 'integer',
        'max_minor' => 'integer',
        'is_active' => 'boolean',
    ];

    public function designations(): HasMany
    {
        return $this->hasMany(HrmDesignation::class, 'grade_id');
    }
}
