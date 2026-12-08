<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospital\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HospLabOrderLine extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'order_id',
        'lab_test_id',
        'quantity',
        'price_minor',
        'amount_minor',
        'result_value',
        'result_text',
        'result_flag',
        'resulted_at',
        'resulted_by',
    ];

    protected $casts = [
        'order_id' => 'integer',
        'lab_test_id' => 'integer',
        'quantity' => 'decimal:3',
        'price_minor' => 'integer',
        'amount_minor' => 'integer',
        'result_value' => 'decimal:3',
        'resulted_at' => 'datetime',
        'resulted_by' => 'integer',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(HospLabOrder::class, 'order_id');
    }

    public function labTest(): BelongsTo
    {
        return $this->belongsTo(HospLabTest::class, 'lab_test_id');
    }
}
