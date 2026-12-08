<?php

declare(strict_types=1);

namespace Ibiz\Modules\Bar\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An open tab: a running bill for a table or a walk-in guest. `terminal_id`
 * and `reservation_id` are soft references — never cross-module foreign keys.
 */
class BarTab extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    public const STATUS_OPEN = 'open';

    public const STATUS_CLOSED = 'closed';

    /** @var array<int, string> */
    public const STATUSES = [
        self::STATUS_OPEN,
        self::STATUS_CLOSED,
    ];

    protected $fillable = [
        'table_id',
        'name',
        'opened_at',
        'closed_at',
        'status',
        'terminal_id',
        'reservation_id',
        'total_minor',
    ];

    protected $casts = [
        'table_id' => 'integer',
        'terminal_id' => 'integer',
        'reservation_id' => 'integer',
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
        'total_minor' => 'integer',
    ];

    public function table(): BelongsTo
    {
        return $this->belongsTo(BarTable::class, 'table_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(BarOrder::class, 'tab_id');
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }
}
