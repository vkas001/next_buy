<?php

declare(strict_types=1);

namespace Ibiz\Modules\Appointments\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A bookable resource. `resource_type` names the vertical's noun; `capacity`
 * greater than one allows concurrent bookings (capped by the slot's capacity).
 */
class ApptResource extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    public const TYPES = ['doctor', 'room', 'table', 'court', 'station', 'chair', 'consultant', 'other'];

    protected $fillable = [
        'department_id',
        'resource_type',
        'code',
        'name',
        'capacity',
        'color',
        'attributes',
        'is_active',
    ];

    protected $casts = [
        'department_id' => 'integer',
        'capacity' => 'integer',
        'attributes' => 'array',
        'is_active' => 'boolean',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(ApptDepartment::class, 'department_id');
    }

    public function slots(): HasMany
    {
        return $this->hasMany(ApptSlot::class, 'resource_id');
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(ApptAppointment::class, 'resource_id');
    }
}
