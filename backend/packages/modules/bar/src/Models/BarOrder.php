<?php

declare(strict_types=1);

namespace Ibiz\Modules\Bar\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A POS order placed against a tab. `total_minor` is always recomputed
 * server-side from the lines; `terminal_id` is a soft reference.
 */
class BarOrder extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    public const TYPE_DINE_IN = 'dine_in';

    public const TYPE_TAKEAWAY = 'takeaway';

    public const TYPE_DELIVERY = 'delivery';

    /** @var array<int, string> */
    public const TYPES = [
        self::TYPE_DINE_IN,
        self::TYPE_TAKEAWAY,
        self::TYPE_DELIVERY,
    ];

    public const STATUS_OPEN = 'open';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    /** @var array<int, string> */
    public const STATUSES = [
        self::STATUS_OPEN,
        self::STATUS_COMPLETED,
        self::STATUS_CANCELLED,
    ];

    protected $fillable = [
        'tab_id',
        'order_no',
        'type',
        'terminal_id',
        'status',
        'total_minor',
    ];

    protected $casts = [
        'tab_id' => 'integer',
        'terminal_id' => 'integer',
        'total_minor' => 'integer',
    ];

    public function tab(): BelongsTo
    {
        return $this->belongsTo(BarTab::class, 'tab_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(BarOrderLine::class, 'order_id');
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_CANCELLED], true);
    }
}
