<?php

namespace Ibiz\Modules\Masters\Models;

use App\Traits\CompanyScoped;
use Ibiz\Modules\Masters\Database\Factories\CashDenominationFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[UseFactory(CashDenominationFactory::class)]
class CashDenomination extends Model
{
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'name',
        'code',
        'value',
        'type',
        'currency_id',
        'color',
        'image_path',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'value' => 'integer',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_id');
    }
}
