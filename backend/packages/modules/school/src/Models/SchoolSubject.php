<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A subject catalogue row, year-independent.
 */
class SchoolSubject extends Model
{
    use CompanyScoped;

    protected $table = 'school_subjects';

    protected $fillable = [
        'name',
        'code',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * @param  Builder<SchoolSubject>  $query
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function sectionSubjects(): HasMany
    {
        return $this->hasMany(SchoolSectionSubject::class, 'subject_id');
    }
}
