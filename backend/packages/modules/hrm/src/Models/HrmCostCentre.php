<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hrm\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A cost centre — an optional costing bucket an employee can be posted to
 * (plan §16 H13). Company-tier master, branch-scopeable like departments.
 */
class HrmCostCentre extends Model
{
    use CompanyScoped, SoftDeletes;

    protected $table = 'hrm_cost_centres';

    protected $fillable = [
        'name',
        'code',
        'branch_id',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function employees(): HasMany
    {
        return $this->hasMany(HrmEmployee::class, 'cost_centre_id');
    }
}
