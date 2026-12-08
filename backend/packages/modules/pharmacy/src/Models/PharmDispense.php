<?php

declare(strict_types=1);

namespace Ibiz\Modules\Pharmacy\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A dispensing record. `patient_party_profile_id` is a soft reference to a
 * party profile. `total_minor` is always the server-recomputed sum of the
 * line `amount_minor` values.
 */
class PharmDispense extends Model
{
    use CompanyScoped;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_DISPENSED = 'dispensed';

    public const STATUS_RETURNED = 'returned';

    /** @var array<int, string> */
    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_DISPENSED,
        self::STATUS_RETURNED,
    ];

    protected $fillable = [
        'patient_party_profile_id',
        'dispense_no',
        'dispensed_at',
        'status',
        'total_minor',
    ];

    protected $casts = [
        'patient_party_profile_id' => 'integer',
        'dispensed_at' => 'datetime',
        'total_minor' => 'integer',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(PharmDispenseLine::class, 'dispense_id');
    }
}
