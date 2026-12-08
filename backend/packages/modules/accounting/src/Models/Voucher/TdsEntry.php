<?php

namespace Ibiz\Modules\Accounting\Models\Voucher;

use App\Models\User;
use App\Traits\CompanyScoped;
use Ibiz\Modules\Accounting\Models\Account;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Ibiz\Modules\Tax\Models\TdsCategory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TdsEntry extends Model
{
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'fiscal_year_id',
        'source_type',
        'source_id',
        'party_id',
        'tds_category_id',
        'base_amount',
        'rate',
        'tds_amount',
        'entry_date_en',
        'entry_date_np',
        'voucher_id',
        'status',
        'remarks',
        'created_by',
    ];

    protected $casts = [
        'base_amount' => 'integer',
        'rate' => 'decimal:2',
        'tds_amount' => 'integer',
        'entry_date_en' => 'date',
    ];

    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class);
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'party_id');
    }

    public function tdsCategory(): BelongsTo
    {
        return $this->belongsTo(TdsCategory::class);
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
