<?php

declare(strict_types=1);

namespace Ibiz\Modules\Recruitment\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A job posting for a requisition (careers page or external board).
 */
class RecJobPosting extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    public const CHANNEL_CAREERS_PAGE = 'careers_page';

    public const CHANNEL_EXTERNAL_BOARD = 'external_board';

    public const CHANNEL_REFERRAL = 'referral';

    public const CHANNEL_INTERNAL = 'internal';

    /** @var array<int, string> */
    public const CHANNELS = [
        self::CHANNEL_CAREERS_PAGE,
        self::CHANNEL_EXTERNAL_BOARD,
        self::CHANNEL_REFERRAL,
        self::CHANNEL_INTERNAL,
    ];

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_CLOSED = 'closed';

    /** @var array<int, string> */
    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_PUBLISHED,
        self::STATUS_CLOSED,
    ];

    protected $table = 'rec_job_postings';

    protected $fillable = [
        'requisition_id',
        'title',
        'channel',
        'external_url',
        'status',
        'published_at',
        'closed_at',
        'is_active',
    ];

    protected $attributes = [
        'channel' => self::CHANNEL_CAREERS_PAGE,
        'status' => self::STATUS_DRAFT,
        'is_active' => true,
    ];

    protected $casts = [
        'requisition_id' => 'integer',
        'published_at' => 'datetime',
        'closed_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    public function requisition(): BelongsTo
    {
        return $this->belongsTo(RecJobRequisition::class, 'requisition_id');
    }

    public function applicants(): HasMany
    {
        return $this->hasMany(RecApplicant::class, 'posting_id');
    }
}
