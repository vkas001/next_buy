<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A student. `party_profile_id` is a soft reference to the parties module.
 * The class/section/roll columns are the active-year enrollment shortcut.
 */
class SchoolStudent extends Model
{
    use CompanyScoped;

    protected $table = 'school_students';

    protected $fillable = [
        'party_profile_id',
        'admission_no',
        'class_id',
        'section_id',
        'roll_no',
        'guardian_name',
        'guardian_phone',
        'is_active',
    ];

    protected $casts = [
        'party_profile_id' => 'integer',
        'class_id' => 'integer',
        'section_id' => 'integer',
        'is_active' => 'boolean',
    ];

    /**
     * @param  Builder<SchoolStudent>  $query
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(SchoolSection::class, 'section_id');
    }

    public function attendance(): HasMany
    {
        return $this->hasMany(SchoolAttendance::class, 'student_id');
    }
}
