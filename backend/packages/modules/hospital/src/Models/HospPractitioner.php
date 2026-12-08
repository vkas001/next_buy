<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospital\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A practitioner (doctor / consultant). `employee_id` is a soft reference to
 * an hrm employee — never a cross-module foreign key.
 */
class HospPractitioner extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    protected $fillable = [
        'employee_id',
        'name',
        'specialty',
        'qualification',
        'nmc_no',
        'is_active',
    ];

    protected $casts = [
        'employee_id' => 'integer',
        'is_active' => 'boolean',
    ];

    public function encounters(): HasMany
    {
        return $this->hasMany(HospEncounter::class, 'practitioner_id');
    }
}
