<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hrm\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A department in the company org chart. Optionally nested and branch-scoped.
 */
class HrmDepartment extends Model
{
    use CompanyScoped, SoftDeletes;

    protected $table = 'hrm_departments';

    protected $fillable = [
        'name',
        'code',
        'parent_id',
        'branch_id',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function employees(): HasMany
    {
        return $this->hasMany(HrmEmployee::class, 'department_id');
    }
}
