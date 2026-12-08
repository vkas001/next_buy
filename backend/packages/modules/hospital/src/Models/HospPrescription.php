<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospital\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A prescription line attached to an encounter.
 */
class HospPrescription extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'encounter_id',
        'drug_name',
        'dosage',
        'frequency',
        'duration',
        'instructions',
    ];

    protected $casts = [
        'encounter_id' => 'integer',
    ];

    public function encounter(): BelongsTo
    {
        return $this->belongsTo(HospEncounter::class, 'encounter_id');
    }
}
