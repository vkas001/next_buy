<?php

declare(strict_types=1);

namespace Ibiz\Modules\Recruitment\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An offer extended to an applicant (status-only; e-signature deferred).
 */
class RecOffer extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_SENT = 'sent';

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_DECLINED = 'declined';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_WITHDRAWN = 'withdrawn';

    /** @var array<int, string> */
    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_SENT,
        self::STATUS_ACCEPTED,
        self::STATUS_DECLINED,
        self::STATUS_EXPIRED,
        self::STATUS_WITHDRAWN,
    ];

    protected $table = 'rec_offers';

    protected $fillable = [
        'applicant_id',
        'requisition_id',
        'compensation_summary',
        'status',
        'offered_on',
        'responded_on',
        'expires_on',
        'is_active',
    ];

    protected $attributes = [
        'status' => self::STATUS_DRAFT,
        'is_active' => true,
    ];

    protected $casts = [
        'applicant_id' => 'integer',
        'requisition_id' => 'integer',
        'offered_on' => 'date',
        'responded_on' => 'date',
        'expires_on' => 'date',
        'is_active' => 'boolean',
    ];

    public function applicant(): BelongsTo
    {
        return $this->belongsTo(RecApplicant::class, 'applicant_id');
    }

    public function requisition(): BelongsTo
    {
        return $this->belongsTo(RecJobRequisition::class, 'requisition_id');
    }
}
