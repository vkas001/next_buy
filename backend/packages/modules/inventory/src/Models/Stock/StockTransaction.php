<?php

namespace Ibiz\Modules\Inventory\Models\Stock;

use App\Models\User;
use App\Support\Modules\ModuleEvents;
use App\Traits\CompanyScoped;
use Database\Factories\Tenant\Stock\StockTransactionFactory;
use Ibiz\Contracts\Events\TransactionPosted;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Ibiz\Modules\Inventory\Models\Item\ItemVariant;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class StockTransaction extends Model
{
    /** @use HasFactory<StockTransactionFactory> */
    use CompanyScoped, HasFactory;

    protected static function booted(): void
    {
        static::deleting(function () {
            abort(409, 'Stock transaction records cannot be deleted. Cancel or reverse the transaction instead.');
        });

        static::created(function (self $model): void {
            $companyId = ModuleEvents::activeCompanyId();
            if ($companyId === null) {
                return;
            }
            ModuleEvents::dispatch(new TransactionPosted(
                module: 'inventory',
                referenceType: 'stock_transaction',
                referenceId: (int) $model->getKey(),
                companyId: $companyId,
                amounts: [
                    'item_id' => $model->item_id,
                    'quantity' => $model->quantity,
                    'amount' => $model->amount,
                    'movement_type' => $model->movement_type,
                ],
            ));
        });
    }

    protected $fillable = [
        'transaction_number',
        'fiscal_year_id',
        'branch_id',

        'stock_transaction_type_id',
        'item_id',
        'item_variant_id',
        'unit_id',
        'item_unit_id',
        'batch_id',
        'stock_batch_id',
        'stock_master_id',
        'transaction_type',
        'movement_type',
        'quantity',
        'quantity_in_unit',
        'quantity_in',
        'quantity_out',
        'unit_cost',
        'rate',
        'total_cost',
        'amount',
        'balance_quantity',
        'reference_type',
        'reference_id',
        'reference_number',
        'status',
        'transaction_date',
        'movement_date_en',
        'movement_date_np',
        'meta_data',
        'remarks',
        'narration',
        'notes',
        'created_by',
        'unit_price',
        'total_price',
        'cancelled_by',
        'cancelled_at',
        'cancellation_reason',
    ];

    protected $casts = [
        'quantity' => 'decimal:3',
        'quantity_in_unit' => 'decimal:3',
        'quantity_in' => 'decimal:3',
        'quantity_out' => 'decimal:3',
        'unit_cost' => 'integer',
        'total_cost' => 'integer',
        'balance_quantity' => 'decimal:3',
        'transaction_date' => 'date',
        'movement_date_en' => 'date',
        'cancelled_at' => 'datetime',
        'meta_data' => 'array',
    ];

    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function itemUnit(): BelongsTo
    {
        return $this->belongsTo(ItemUnit::class);
    }

    public function itemVariant(): BelongsTo
    {
        return $this->belongsTo(ItemVariant::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ItemUnit::class, 'unit_id');
    }

    public function stockMaster(): BelongsTo
    {
        return $this->belongsTo(StockMaster::class);
    }

    public function stockTransactionType(): BelongsTo
    {
        return $this->belongsTo(StockTransactionType::class, 'stock_transaction_type_id');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(StockBatch::class, 'stock_batch_id');
    }

    public function stockBatch(): BelongsTo
    {
        return $this->batch();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function reference(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'reference_type', 'reference_id');
    }
}
