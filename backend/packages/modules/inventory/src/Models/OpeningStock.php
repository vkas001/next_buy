<?php

namespace Ibiz\Modules\Inventory\Models;

use App\Models\User;
use App\Traits\CompanyScoped;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Ibiz\Modules\Inventory\Models\Item\ItemVariant;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OpeningStock extends Model
{
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'item_id',
        'item_variant_id',
        'batch_number',
        'expiry_date',
        'manufacturing_date',
        'quantity',
        'unit_cost',
        'item_unit_id',
        'fiscal_year_id',
        'is_locked',
        'locked_at',
        'locked_by',
        'recorded_at',
        'recorded_by',
        'verified_at',
        'verified_by',
        'notes',
    ];

    protected $casts = [
        'expiry_date' => 'date',
        'manufacturing_date' => 'date',
        'quantity' => 'decimal:3',
        'unit_cost' => 'integer',
        'total_value' => 'integer',
        'is_locked' => 'boolean',
        'locked_at' => 'datetime',
        'recorded_at' => 'datetime',
        'verified_at' => 'datetime',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function itemUnit(): BelongsTo
    {
        return $this->belongsTo(ItemUnit::class);
    }

    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class);
    }

    public function itemVariant(): BelongsTo
    {
        return $this->belongsTo(ItemVariant::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function lockedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'locked_by');
    }
}
