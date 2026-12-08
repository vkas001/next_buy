<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Admissions funnel — an enquiry (walk-in/phone/website/referral).
 */
class SchoolAdmissionEnquiry extends Model
{
    use CompanyScoped;

    public const STATUS_NEW = 'new';

    public const STATUS_CONTACTED = 'contacted';

    public const STATUS_VISITED = 'visited';

    public const STATUS_CONVERTED = 'converted';

    public const STATUS_CLOSED = 'closed';

    /** @var array<int, string> */
    public const STATUSES = [
        self::STATUS_NEW,
        self::STATUS_CONTACTED,
        self::STATUS_VISITED,
        self::STATUS_CONVERTED,
        self::STATUS_CLOSED,
    ];

    /** @var array<int, string> */
    public const SOURCES = ['walk_in', 'phone', 'website', 'referral', 'other'];

    protected $table = 'school_admission_enquiries';

    /** @var array<string, mixed> */
    protected $attributes = [
        'source' => self::SOURCES[0],
        'status' => self::STATUS_NEW,
    ];

    protected $fillable = [
        'person_name',
        'guardian_name',
        'phone',
        'email',
        'source',
        'status',
        'notes',
        'assigned_employee_id',
        'created_by',
    ];

    protected $casts = [
        'assigned_employee_id' => 'integer',
        'created_by' => 'integer',
    ];

    public function applications(): HasMany
    {
        return $this->hasMany(SchoolAdmissionApplication::class, 'enquiry_id');
    }
}
