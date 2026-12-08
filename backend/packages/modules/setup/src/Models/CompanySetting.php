<?php

namespace Ibiz\Modules\Setup\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Singleton company-wide settings row (one per company database).
 *
 * `allow_negative_stock` gates whether an outbound stock movement that would
 * drive `current_quantity` below zero is permitted (default: false — blocked).
 */
class CompanySetting extends Model
{
    use CompanyScoped;
    use HasFactory;

    protected $fillable = [
        'allow_negative_stock',
        'costing_method',
    ];

    protected $casts = [
        'allow_negative_stock' => 'boolean',
    ];

    /**
     * The single settings row for the active company database.
     */
    public static function forCurrentCompany(): ?self
    {
        return static::query()->first();
    }

    /**
     * Whether outbound movements may drive stock negative for this company.
     */
    public static function allowNegativeStock(): bool
    {
        return (bool) (static::query()->value('allow_negative_stock') ?? false);
    }

    /**
     * The active company's stock costing method: `weighted_average` (default)
     * or `fifo`. Only `fifo` is treated as non-default.
     */
    public static function costingMethod(): string
    {
        return static::query()->value('costing_method') === 'fifo' ? 'fifo' : 'weighted_average';
    }
}
