<?php

namespace Ibiz\Modules\Tax\Models;

use App\Traits\CompanyScoped;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Ibiz\Modules\Setup\Models\CompanyUser;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaxReturnPeriod extends Model
{
    use CompanyScoped, HasFactory;

    protected $fillable = [
        'fiscal_year_id',
        'period_name',
        'period_type',
        'start_date_en',
        'start_date_np',
        'end_date_en',
        'end_date_np',
        'return_type',
        'status',
        'filed_at',
        'filed_by',
        'locked_at',
        'locked_by',
        'remarks',
    ];

    protected $casts = [
        'start_date_en' => 'date',
        'end_date_en' => 'date',
        'filed_at' => 'datetime',
        'locked_at' => 'datetime',
    ];

    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class);
    }

    public function filer(): BelongsTo
    {
        return $this->belongsTo(CompanyUser::class, 'filed_by');
    }

    public function locker(): BelongsTo
    {
        return $this->belongsTo(CompanyUser::class, 'locked_by');
    }
}
