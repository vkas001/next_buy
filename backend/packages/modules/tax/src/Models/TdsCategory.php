<?php

namespace Ibiz\Modules\Tax\Models;

use App\Traits\CompanyScoped;
use Ibiz\Modules\Accounting\Models\Voucher\TdsEntry;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TdsCategory extends Model
{
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'code',
        'name',
        'section',
        'rate',
        'applies_to',
        'account_id',
        'payable_account_id',
        'is_active',
        'description',
    ];

    protected $casts = [
        'rate' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function payableAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'payable_account_id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(TdsEntry::class);
    }
}
