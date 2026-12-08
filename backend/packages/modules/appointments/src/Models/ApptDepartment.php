<?php

declare(strict_types=1);

namespace Ibiz\Modules\Appointments\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A service point / queue (hospital OPD department, hotel floor, restaurant
 * section). Generic across verticals.
 */
class ApptDepartment extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    protected $fillable = [
        'name',
        'code',
        'parent_id',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'parent_id' => 'integer',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function resources(): HasMany
    {
        return $this->hasMany(ApptResource::class, 'department_id');
    }

    public function slots(): HasMany
    {
        return $this->hasMany(ApptSlot::class, 'department_id');
    }
}
