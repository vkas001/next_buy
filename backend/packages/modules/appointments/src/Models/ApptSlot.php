<?php

declare(strict_types=1);

namespace Ibiz\Modules\Appointments\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A weekly availability window for a resource and/or department.
 */
class ApptSlot extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'resource_id',
        'department_id',
        'day_of_week',
        'start_time',
        'end_time',
        'capacity',
        'valid_from',
        'valid_to',
        'is_active',
    ];

    protected $casts = [
        'resource_id' => 'integer',
        'department_id' => 'integer',
        'day_of_week' => 'integer',
        'capacity' => 'integer',
        'valid_from' => 'date:Y-m-d',
        'valid_to' => 'date:Y-m-d',
        'is_active' => 'boolean',
    ];

    public function resource(): BelongsTo
    {
        return $this->belongsTo(ApptResource::class, 'resource_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(ApptDepartment::class, 'department_id');
    }
}
