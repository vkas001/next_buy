<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospital\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A clinical encounter (OPD visit or IPD stay). `appointment_id` is a soft
 * reference to the shared appointments capability — never a cross-module FK.
 *
 * Lifecycle: open → closed.
 */
class HospEncounter extends Model
{
    use CompanyScoped;

    public const TYPE_OPD = 'opd';

    public const TYPE_IPD = 'ipd';

    /** @var array<int, string> */
    public const TYPES = [self::TYPE_OPD, self::TYPE_IPD];

    public const STATUS_OPEN = 'open';

    public const STATUS_CLOSED = 'closed';

    /** @var array<int, string> */
    public const STATUSES = [self::STATUS_OPEN, self::STATUS_CLOSED];

    protected $fillable = [
        'patient_id',
        'practitioner_id',
        'appointment_id',
        'type',
        'encounter_at',
        'complaint',
        'diagnosis',
        'vitals',
        'fee_minor',
        'status',
        'closed_at',
    ];

    protected $casts = [
        'patient_id' => 'integer',
        'practitioner_id' => 'integer',
        'appointment_id' => 'integer',
        'encounter_at' => 'datetime',
        'vitals' => 'array',
        'fee_minor' => 'integer',
        'closed_at' => 'datetime',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(HospPatient::class, 'patient_id');
    }

    public function practitioner(): BelongsTo
    {
        return $this->belongsTo(HospPractitioner::class, 'practitioner_id');
    }

    public function prescriptions(): HasMany
    {
        return $this->hasMany(HospPrescription::class, 'encounter_id');
    }

    public function isClosed(): bool
    {
        return $this->status === self::STATUS_CLOSED;
    }
}
