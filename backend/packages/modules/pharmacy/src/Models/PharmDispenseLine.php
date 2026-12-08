<?php

declare(strict_types=1);

namespace Ibiz\Modules\Pharmacy\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A dispensed drug line. `batch_id` is assigned by the FEFO allocator at
 * dispense time; `amount_minor` is quantity × unit price rounded to the minor
 * unit by the server.
 */
class PharmDispenseLine extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'dispense_id',
        'drug_id',
        'batch_id',
        'quantity',
        'unit_price_minor',
        'amount_minor',
    ];

    protected $casts = [
        'dispense_id' => 'integer',
        'drug_id' => 'integer',
        'batch_id' => 'integer',
        'quantity' => 'decimal:3',
        'unit_price_minor' => 'integer',
        'amount_minor' => 'integer',
    ];

    public function dispense(): BelongsTo
    {
        return $this->belongsTo(PharmDispense::class, 'dispense_id');
    }

    public function drug(): BelongsTo
    {
        return $this->belongsTo(PharmDrug::class, 'drug_id');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(PharmBatch::class, 'batch_id');
    }
}
