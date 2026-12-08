<?php

namespace Ibiz\Modules\Inventory\Models\Stock;

use App\Models\User;
use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockAdjustment extends Model
{
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'created_by_user_id',
        'adjustment_number',
        'adjustment_date',
        'adjustment_type',
        'reason',
        'reason_description',
        'status',
        'approved_by_user_id',
        'approved_at',
    ];

    protected $casts = [
        'adjustment_date' => 'date',
        'approved_at' => 'datetime',
    ];

    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function approvedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(StockAdjustmentItem::class);
    }

    public function adjustmentItems(): HasMany
    {
        return $this->items();
    }
}
