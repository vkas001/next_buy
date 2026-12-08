<?php

namespace Ibiz\Modules\Accounting\Models\Voucher;

use App\Models\User;
use App\Support\Modules\ModuleEvents;
use App\Traits\CompanyScoped;
use App\Traits\HasTenantMedia;
use Database\Factories\Tenant\Voucher\VoucherFactory;
use Ibiz\Contracts\Events\TransactionPosted;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Ibiz\Modules\Masters\Support\StampsMoneyPrecision;
use Ibiz\Modules\Tax\Models\TaxReturnPeriod;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Spatie\MediaLibrary\HasMedia;

class Voucher extends Model implements HasMedia
{
    /** @use HasFactory<VoucherFactory> */
    use CompanyScoped, HasFactory, StampsMoneyPrecision;

    use HasTenantMedia;

    protected static function booted(): void
    {
        static::created(function (self $model): void {
            $companyId = ModuleEvents::activeCompanyId();
            if ($companyId === null) {
                return;
            }
            ModuleEvents::dispatch(new TransactionPosted(
                module: 'accounting',
                referenceType: 'voucher',
                referenceId: (int) $model->getKey(),
                companyId: $companyId,
                amounts: [
                    'total_debit' => $model->total_debit,
                    'total_credit' => $model->total_credit,
                    'total_amount' => $model->total_amount,
                    'voucher_type_id' => $model->voucher_type_id,
                ],
            ));
        });
    }

    protected $fillable = [
        'voucher_type_id',
        'fiscal_year_id',
        'voucher_no',
        'manual_no',
        'voucher_date_en',
        'voucher_date_np',
        'reference_no',
        'reference',
        'number',
        'date',
        'total_debit',
        'total_credit',
        'total_amount',
        'source_type',
        'source_id',
        'tax_return_period_id',
        'is_locked',
        'status',
        'posted_at',
        'cancelled_at',
        'cancellation_reason',
        'created_by',
        'approved_by',
        'narration',
        'currency_id',
        'currency_code',
        'amount_factor',
        'calculation_scale',
        'posting_scale',
        'rounding_method',
    ];

    protected $casts = [
        'date' => 'date',
        'voucher_date_en' => 'date',
        'total_debit' => 'integer',
        'total_credit' => 'integer',
        'total_amount' => 'integer',
        'currency_id' => 'integer',
        'amount_factor' => 'integer',
        'calculation_scale' => 'integer',
        'posting_scale' => 'integer',
        'is_locked' => 'boolean',
        'posted_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    /**
     * Voucher belongs to a voucher type
     */
    public function voucherType(): BelongsTo
    {
        return $this->belongsTo(VoucherType::class);
    }

    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function taxReturnPeriod(): BelongsTo
    {
        return $this->belongsTo(TaxReturnPeriod::class);
    }

    /**
     * Voucher has many voucher details
     */
    public function voucherDetails(): HasMany
    {
        return $this->hasMany(VoucherDetail::class);
    }

    public function getVoucherDateEnAttribute($value)
    {
        return $value ?? ($this->attributes['date'] ?? null);
    }

    public function getVoucherNoAttribute($value)
    {
        return $value ?? ($this->attributes['number'] ?? null);
    }

    public function getReferenceNoAttribute($value)
    {
        return $value ?? ($this->attributes['reference'] ?? null);
    }

    public function source(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'source_type', 'source_id');
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('attachments');
    }
}
