<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A section (class + name) students are enrolled into — the operational unit
 * for enrollment, attendance and subjects.
 */
class SchoolSection extends Model
{
    use CompanyScoped;

    protected $table = 'school_sections';

    protected $fillable = [
        'class_id',
        'name',
        'capacity',
        'is_active',
    ];

    protected $casts = [
        'class_id' => 'integer',
        'capacity' => 'integer',
        'is_active' => 'boolean',
    ];

    /**
     * @param  Builder<SchoolSection>  $query
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function sectionSubjects(): HasMany
    {
        return $this->hasMany(SchoolSectionSubject::class, 'section_id');
    }

    public function students(): HasMany
    {
        return $this->hasMany(SchoolStudent::class, 'section_id');
    }

    public function attendance(): HasMany
    {
        return $this->hasMany(SchoolAttendance::class, 'section_id');
    }
}
