<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospital\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HospAdmission extends Model
{
    use CompanyScoped;

    public const STATUS_ADMITTED = 'admitted';

    public const STATUS_DISCHARGED = 'discharged';

    public const STATUS_CANCELLED = 'cancelled';

    /** @var array<int, string> */
    public const STATUSES = [self::STATUS_ADMITTED, self::STATUS_DISCHARGED, self::STATUS_CANCELLED];

    protected $fillable = [
        'patient_id',
        'bed_id',
        'practitioner_id',
        'encounter_id',
        'admitted_at',
        'discharged_at',
        'status',
        'diagnosis',
        'notes',
        'daily_rate_minor',
        'created_by',
    ];

    protected $casts = [
        'patient_id' => 'integer',
        'bed_id' => 'integer',
        'practitioner_id' => 'integer',
        'encounter_id' => 'integer',
        'admitted_at' => 'datetime',
        'discharged_at' => 'datetime',
        'daily_rate_minor' => 'integer',
        'created_by' => 'integer',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(HospPatient::class, 'patient_id');
    }

    public function bed(): BelongsTo
    {
        return $this->belongsTo(HospBed::class, 'bed_id');
    }
}
