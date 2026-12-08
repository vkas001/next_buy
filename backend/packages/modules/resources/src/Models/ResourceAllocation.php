<?php

declare(strict_types=1);

namespace Ibiz\Modules\Resources\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A time-boxed assignment of a resource to a subject. `subject_type`/`subject_id`
 * are a soft reference to whatever the vertical owns (a guest, patient, student,
 * customer, …). `released_on` null means the allocation is still held.
 */
class ResourceAllocation extends Model
{
    use CompanyScoped;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_RELEASED = 'released';

    public const STATUS_CANCELLED = 'cancelled';

    /** @var array<int, string> */
    public const STATUSES = [
        self::STATUS_ACTIVE,
        self::STATUS_RELEASED,
        self::STATUS_CANCELLED,
    ];

    protected $fillable = [
        'resource_id',
        'subject_type',
        'subject_id',
        'allocated_on',
        'released_on',
        'status',
        'notes',
    ];

    protected $attributes = [
        'status' => self::STATUS_ACTIVE,
    ];

    protected $casts = [
        'allocated_on' => 'datetime',
        'released_on' => 'datetime',
    ];

    public function resource(): BelongsTo
    {
        return $this->belongsTo(Resource::class, 'resource_id');
    }
}
