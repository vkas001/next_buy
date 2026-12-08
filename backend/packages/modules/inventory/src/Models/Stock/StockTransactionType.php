<?php

namespace Ibiz\Modules\Inventory\Models\Stock;

use App\Traits\CompanyScoped;
use Ibiz\Modules\Inventory\Database\Factories\StockTransactionTypeFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[UseFactory(StockTransactionTypeFactory::class)]
class StockTransactionType extends Model
{
    protected $table = 'stock_transaction_types';

    /** @use HasFactory<StockTransactionTypeFactory> */
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'code',
        'name',
        'movement_type',
        'affects_valuation',
        'affects_accounting',
        'description',
    ];

    protected $casts = [
        'affects_valuation' => 'boolean',
        'affects_accounting' => 'boolean',
    ];

    public function stockTransactions(): HasMany
    {
        return $this->hasMany(StockTransaction::class, 'stock_transaction_type_id');
    }
}
