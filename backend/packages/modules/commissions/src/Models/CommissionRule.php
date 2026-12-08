<?php

declare(strict_types=1);

namespace Ibiz\Modules\Commissions\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An effective-dated commission rule. Exactly one of `employee_id`, `role_id`
 * or `item_group_id` is set (or none for a global fallback); `commission_type`
 * is `percentage` (uses `rate_bps`) or `flat` (uses `flat_minor`).
 */
class CommissionRule extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    public const TYPE_PERCENTAGE = 'percentage';

    public const TYPE_FLAT = 'flat';

    /** @var array<int, string> */
    public const TYPES = [
        self::TYPE_PERCENTAGE,
        self::TYPE_FLAT,
    ];

    protected $fillable = [
        'name',
        'employee_id',
        'role_id',
        'item_group_id',
        'commission_type',
        'rate_bps',
        'flat_minor',
        'effective_from',
        'effective_to',
        'priority',
        'is_active',
    ];

    protected $casts = [
        'employee_id' => 'integer',
        'role_id' => 'integer',
        'item_group_id' => 'integer',
        'rate_bps' => 'integer',
        'flat_minor' => 'integer',
        'effective_from' => 'date',
        'effective_to' => 'date',
        'priority' => 'integer',
        'is_active' => 'boolean',
    ];

    /**
     * Rules that are active and cover the given date.
     */
    public function scopeEffectiveOn(Builder $query, \DateTimeInterface|string $on): Builder
    {
        $date = $on instanceof \DateTimeInterface ? $on->format('Y-m-d') : (string) $on;

        return $query
            ->where('is_active', true)
            ->whereDate('effective_from', '<=', $date)
            ->where(function (Builder $q) use ($date): void {
                $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date);
            });
    }
}
