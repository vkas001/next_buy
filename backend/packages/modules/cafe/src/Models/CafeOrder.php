<?php

declare(strict_types=1);

namespace Ibiz\Modules\Cafe\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A cafe / restaurant order. `total_minor` is always recomputed server-side
 * from the lines.
 */
class CafeOrder extends Model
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
        'table_id',
        'order_no',
        'type',
        'status',
        'total_minor',
        'tip_minor',
        'sales_document_id',
    ];

    protected $casts = [
        'table_id' => 'integer',
        'total_minor' => 'integer',
        'tip_minor' => 'integer',
        'sales_document_id' => 'integer',
    ];

    public function table(): BelongsTo
    {
        return $this->belongsTo(CafeTable::class, 'table_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(CafeOrderLine::class, 'order_id');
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
