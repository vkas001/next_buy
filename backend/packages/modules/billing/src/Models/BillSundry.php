<?php

namespace Ibiz\Modules\Billing\Models;

use App\Traits\CompanyScoped;
use Ibiz\Modules\Accounting\Models\Account;
use Ibiz\Modules\Masters\Models\TaxCategory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class BillSundry extends Model
{
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'document_type',
        'document_id',
        'bill_sundry_type_id',
        'label',
        'calc_type',
        'apply_on',
        'nature',
        'rate',
        'amount',
        'affects_tax_summary',
        'sort_order',
    ];

    protected $casts = [
        'rate' => 'decimal:3',
        'amount' => 'integer',
        'affects_tax_summary' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function document(): MorphTo
    {
        return $this->morphTo();
    }

    public function billSundryType(): BelongsTo
    {
        return $this->belongsTo(BillSundryType::class, 'bill_sundry_type_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function payableAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'payable_account_id');
    }

    public function receivableAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'receivable_account_id');
    }

    public function vatTaxCategory(): BelongsTo
    {
        return $this->belongsTo(TaxCategory::class, 'vat_tax_category_id');
    }
}
