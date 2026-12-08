<?php

namespace Ibiz\Modules\Inventory\Models\Stock;

use App\Models\User;
use App\Traits\CompanyScoped;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Ibiz\Modules\Setup\Models\Branch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockTransfer extends Model
{
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'fiscal_year_id',
        'from_branch_id',
        'to_branch_id',
        'transfer_no',
        'transfer_date_en',
        'transfer_date_np',
        'status',
        'narration',
        'created_by',
        'approved_by',
        'posted_at',
        'cancelled_at',
        'cancellation_reason',
    ];

    protected $casts = [
        'transfer_date_en' => 'date',
        'posted_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class);
    }

    public function fromBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'from_branch_id');
    }

    public function toBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'to_branch_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(StockTransferItem::class);
    }

    public function stockTransferItems(): HasMany
    {
        return $this->items();
    }
}
