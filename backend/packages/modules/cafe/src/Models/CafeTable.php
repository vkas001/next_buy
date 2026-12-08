<?php

declare(strict_types=1);

namespace Ibiz\Modules\Cafe\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A physical cafe / restaurant table. Its `status` is derived from live
 * orders: a table with an open order is occupied; otherwise it is free.
 */
class CafeTable extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    public const STATUS_FREE = 'free';

    public const STATUS_OCCUPIED = 'occupied';

    public const STATUS_RESERVED = 'reserved';

    /** @var array<int, string> */
    public const STATUSES = [
        self::STATUS_FREE,
        self::STATUS_OCCUPIED,
        self::STATUS_RESERVED,
    ];

    protected $fillable = [
        'name',
        'code',
        'area',
        'seats',
        'status',
        'is_active',
    ];

    protected $casts = [
        'seats' => 'integer',
        'is_active' => 'boolean',
    ];
}
