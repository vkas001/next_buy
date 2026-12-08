<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Admissions funnel — an application (optionally from an enquiry).
 */
class SchoolAdmissionApplication extends Model
{
    use CompanyScoped;

    public const STATUS_APPLIED = 'applied';

    public const STATUS_SCREENED = 'screened';

    public const STATUS_INTERVIEWED = 'interviewed';

    public const STATUS_OFFERED = 'offered';

    public const STATUS_ADMITTED = 'admitted';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_WITHDRAWN = 'withdrawn';

    /** @var array<int, string> */
    public const STATUSES = [
        self::STATUS_APPLIED,
        self::STATUS_SCREENED,
        self::STATUS_INTERVIEWED,
        self::STATUS_OFFERED,
        self::STATUS_ADMITTED,
        self::STATUS_REJECTED,
        self::STATUS_WITHDRAWN,
    ];

    protected $table = 'school_admission_applications';

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => self::STATUS_APPLIED,
    ];

    protected $fillable = [
        'enquiry_id',
        'applicant_no',
        'person_name',
        'guardian_name',
        'guardian_phone',
        'class_id',
        'status',
        'applied_on',
        'student_id',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'enquiry_id' => 'integer',
        'class_id' => 'integer',
        'student_id' => 'integer',
        'applied_on' => 'date:Y-m-d',
        'created_by' => 'integer',
    ];

    public function enquiry(): BelongsTo
    {
        return $this->belongsTo(SchoolAdmissionEnquiry::class, 'enquiry_id');
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(SchoolStudent::class, 'student_id');
    }

    /**
     * Auto-number an application when the caller did not supply an applicant_no.
     */
    protected static function booted(): void
    {
        static::creating(function (self $application): void {
            if (empty($application->applicant_no)) {
                $sequence = ((int) static::query()->max('id')) + 1;
                $application->applicant_no = 'APP-'.str_pad((string) $sequence, 5, '0', STR_PAD_LEFT);
            }
        });
    }
}
