<?php

declare(strict_types=1);

namespace Ibiz\Modules\Performance\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Continuous feedback / 1-on-1 note / Performance Improvement Plan (PIP)
 * (plan §16 H10). A PIP is a feedback row with `is_pip = true` and a
 * `pip_status` lifecycle.
 */
class PerfFeedback extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    public const TYPE_FEEDBACK = 'feedback';

    public const TYPE_ONE_ON_ONE = 'one_on_one';

    public const TYPE_PIP = 'pip';

    /** @var array<int, string> */
    public const TYPES = [self::TYPE_FEEDBACK, self::TYPE_ONE_ON_ONE, self::TYPE_PIP];

    public const PIP_ACTIVE = 'active';

    public const PIP_COMPLETED = 'completed';

    public const PIP_EXTENDED = 'extended';

    public const PIP_CLOSED = 'closed';

    /** @var array<int, string> */
    public const PIP_STATUSES = [
        self::PIP_ACTIVE,
        self::PIP_COMPLETED,
        self::PIP_EXTENDED,
        self::PIP_CLOSED,
    ];

    protected $table = 'perf_feedback';

    protected $fillable = [
        'employee_id',
        'author_employee_id',
        'type',
        'content',
        'rating',
        'is_pip',
        'pip_status',
        'pip_due_on',
        'occurred_on',
        'is_private',
    ];

    protected $attributes = [
        'type' => self::TYPE_FEEDBACK,
        'is_pip' => false,
        'is_private' => false,
    ];

    protected $casts = [
        'employee_id' => 'integer',
        'author_employee_id' => 'integer',
        'rating' => 'integer',
        'is_pip' => 'boolean',
        'pip_due_on' => 'date',
        'occurred_on' => 'date',
        'is_private' => 'boolean',
    ];

    public function isOpenPip(): bool
    {
        return $this->is_pip
            && in_array($this->pip_status, [self::PIP_ACTIVE, self::PIP_EXTENDED], true);
    }
}
