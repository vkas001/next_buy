<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchoolExamMark extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'exam_subject_id',
        'student_id',
        'marks',
        'is_absent',
        'remarks',
        'entered_by',
    ];

    protected $casts = [
        'exam_subject_id' => 'integer',
        'student_id' => 'integer',
        'marks' => 'decimal:2',
        'is_absent' => 'boolean',
        'entered_by' => 'integer',
    ];

    public function examSubject(): BelongsTo
    {
        return $this->belongsTo(SchoolExamSubject::class, 'exam_subject_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(SchoolStudent::class, 'student_id');
    }
}
