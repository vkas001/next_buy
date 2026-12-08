<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A subject offered by a section. UNIQUE(section_id, subject_id).
 */
class SchoolSectionSubject extends Model
{
    use CompanyScoped;

    protected $table = 'school_section_subjects';

    protected $fillable = [
        'section_id',
        'subject_id',
        'teacher_employee_id',
        'is_active',
    ];

    protected $casts = [
        'section_id' => 'integer',
        'subject_id' => 'integer',
        'teacher_employee_id' => 'integer',
        'is_active' => 'boolean',
    ];

    public function section(): BelongsTo
    {
        return $this->belongsTo(SchoolSection::class, 'section_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(SchoolSubject::class, 'subject_id');
    }
}
