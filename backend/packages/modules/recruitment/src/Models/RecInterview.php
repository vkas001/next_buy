<?php

declare(strict_types=1);

namespace Ibiz\Modules\Recruitment\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An interview and its scorecard for an applicant.
 */
class RecInterview extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    public const MODE_IN_PERSON = 'in_person';

    public const MODE_PHONE = 'phone';

    public const MODE_VIDEO = 'video';

    /** @var array<int, string> */
    public const MODES = [
        self::MODE_IN_PERSON,
        self::MODE_PHONE,
        self::MODE_VIDEO,
    ];

    public const STATUS_SCHEDULED = 'scheduled';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_NO_SHOW = 'no_show';

    /** @var array<int, string> */
    public const STATUSES = [
        self::STATUS_SCHEDULED,
        self::STATUS_COMPLETED,
        self::STATUS_CANCELLED,
        self::STATUS_NO_SHOW,
    ];

    /** @var array<int, string> */
    public const RECOMMENDATIONS = [
        'strong_hire',
        'hire',
        'no_hire',
        'strong_no_hire',
    ];

    protected $table = 'rec_interviews';

    protected $fillable = [
        'applicant_id',
        'round',
        'scheduled_at',
        'mode',
        'interviewer_id',
        'technical_score',
        'communication_score',
        'culture_score',
        'recommendation',
        'comments',
        'status',
    ];

    protected $attributes = [
        'mode' => self::MODE_IN_PERSON,
        'status' => self::STATUS_SCHEDULED,
    ];

    protected $casts = [
        'applicant_id' => 'integer',
        'interviewer_id' => 'integer',
        'scheduled_at' => 'datetime',
        'technical_score' => 'integer',
        'communication_score' => 'integer',
        'culture_score' => 'integer',
    ];

    public function applicant(): BelongsTo
    {
        return $this->belongsTo(RecApplicant::class, 'applicant_id');
    }
}
