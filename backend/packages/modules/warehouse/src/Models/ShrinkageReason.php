<?php

declare(strict_types=1);

namespace Ibiz\Modules\Warehouse\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * Discrepancy / shrinkage reason taxonomy used by count variance lines and
 * write-offs so shrinkage is reportable by cause.
 */
class ShrinkageReason extends Model
{
    use CompanyScoped;

    public const CATEGORY_DAMAGE = 'damage';

    public const CATEGORY_THEFT = 'theft';

    public const CATEGORY_EXPIRY = 'expiry';

    public const CATEGORY_SAMPLE = 'sample';

    public const CATEGORY_MISCOUNT = 'miscount';

    public const CATEGORY_OTHER = 'other';

    /** @var array<int, string> */
    public const CATEGORIES = [
        self::CATEGORY_DAMAGE,
        self::CATEGORY_THEFT,
        self::CATEGORY_EXPIRY,
        self::CATEGORY_SAMPLE,
        self::CATEGORY_MISCOUNT,
        self::CATEGORY_OTHER,
    ];

    protected $table = 'wh_shrinkage_reasons';

    protected $fillable = [
        'code',
        'name',
        'category',
        'is_active',
    ];

    protected $attributes = [
        'category' => self::CATEGORY_OTHER,
        'is_active' => true,
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];
}
