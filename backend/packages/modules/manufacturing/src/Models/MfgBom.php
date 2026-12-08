<?php

declare(strict_types=1);

namespace Ibiz\Modules\Manufacturing\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A bill of materials (BOM) header. `product_item_id` is a soft reference to
 * an inventory item — never a cross-module foreign key.
 */
class MfgBom extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    protected $table = 'mfg_boms';

    protected $fillable = [
        'product_item_id',
        'name',
        'code',
        'output_quantity',
        'is_active',
    ];

    protected $casts = [
        'product_item_id' => 'integer',
        'output_quantity' => 'decimal:3',
        'is_active' => 'boolean',
    ];

    /**
     * @return HasMany<MfgBomLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(MfgBomLine::class, 'bom_id');
    }

    /**
     * @return HasMany<MfgProductionOrder, $this>
     */
    public function productionOrders(): HasMany
    {
        return $this->hasMany(MfgProductionOrder::class, 'bom_id');
    }
}
