<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchoolFeeReceipt extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'invoice_id', 'receipt_no', 'paid_on', 'amount_minor',
        'method', 'reference', 'notes', 'created_by',
    ];

    protected $casts = [
        'invoice_id' => 'integer',
        'paid_on' => 'date:Y-m-d',
        'amount_minor' => 'integer',
        'created_by' => 'integer',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SchoolFeeInvoice::class, 'invoice_id');
    }
}
