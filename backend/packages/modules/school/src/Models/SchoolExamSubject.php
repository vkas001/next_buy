<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SchoolExamSubject extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'examination_id',
        'subject_id',
        'max_marks',
        'pass_marks',
        'is_active',
    ];

    protected $casts = [
        'examination_id' => 'integer',
        'subject_id' => 'integer',
        'max_marks' => 'decimal:2',
        'pass_marks' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function examination(): BelongsTo
    {
        return $this->belongsTo(SchoolExamination::class, 'examination_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(SchoolSubject::class, 'subject_id');
    }

    public function marks(): HasMany
    {
        return $this->hasMany(SchoolExamMark::class, 'exam_subject_id');
    }
}
