<?php

declare(strict_types=1);

namespace Ibiz\Modules\Manufacturing\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A component line on a bill of materials. `component_item_id` is a soft
 * reference to an inventory item; `unit_cost_minor` is integer minor units.
 */
class MfgBomLine extends Model
{
    use CompanyScoped;

    protected $table = 'mfg_bom_lines';

    protected $fillable = [
        'bom_id',
        'component_item_id',
        'description',
        'quantity',
        'unit_cost_minor',
    ];

    protected $casts = [
        'bom_id' => 'integer',
        'component_item_id' => 'integer',
        'quantity' => 'decimal:3',
        'unit_cost_minor' => 'integer',
    ];

    /**
     * @return BelongsTo<MfgBom, $this>
     */
    public function bom(): BelongsTo
    {
        return $this->belongsTo(MfgBom::class, 'bom_id');
    }
}
