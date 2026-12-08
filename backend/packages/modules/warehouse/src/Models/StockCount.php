<?php

declare(strict_types=1);

namespace Ibiz\Modules\Warehouse\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A cycle-count / stock-take session. `abc_class` scopes an ABC cycle count and
 * `blind` hides expected quantities from the counter until approval.
 */
class StockCount extends Model
{
    use CompanyScoped;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_COUNTING = 'counting';

    public const STATUS_PENDING_APPROVAL = 'pending_approval';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CANCELLED = 'cancelled';

    /** @var array<int, string> */
    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_COUNTING,
        self::STATUS_PENDING_APPROVAL,
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
        self::STATUS_CANCELLED,
    ];

    /** @var array<int, string> */
    public const ABC_CLASSES = ['A', 'B', 'C'];

    protected $table = 'wh_stock_counts';

    protected $fillable = [
        'count_number',
        'branch_id',
        'location_id',
        'abc_class',
        'blind',
        'status',
        'count_date',
        'notes',
        'created_by',
        'approved_by',
        'approved_at',
        'rejected_reason',
    ];

    protected $attributes = [
        'blind' => true,
        'status' => self::STATUS_DRAFT,
    ];

    protected $casts = [
        'branch_id' => 'integer',
        'location_id' => 'integer',
        'blind' => 'boolean',
        'count_date' => 'date',
        'created_by' => 'integer',
        'approved_by' => 'integer',
        'approved_at' => 'datetime',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(StockCountLine::class, 'stock_count_id');
    }

    public function isLocked(): bool
    {
        return in_array($this->status, [self::STATUS_APPROVED, self::STATUS_CANCELLED], true);
    }
}
