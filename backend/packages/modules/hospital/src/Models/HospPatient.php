<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospital\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A hospital patient registry record. `party_profile_id` is a soft reference
 * to the core party profile, which holds the canonical demographics.
 */
class HospPatient extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    protected $fillable = [
        'party_profile_id',
        'patient_no',
        'dob',
        'gender',
        'blood_group',
        'emergency_contact',
        'allergies',
        'is_active',
    ];

    protected $casts = [
        'party_profile_id' => 'integer',
        'dob' => 'date:Y-m-d',
        'is_active' => 'boolean',
    ];

    public function encounters(): HasMany
    {
        return $this->hasMany(HospEncounter::class, 'patient_id');
    }
}
