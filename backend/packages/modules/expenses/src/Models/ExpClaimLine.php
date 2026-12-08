<?php

declare(strict_types=1);

namespace Ibiz\Modules\Expenses\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A single expense line on a claim. `amount_minor` is an integer in minor units.
 */
class ExpClaimLine extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'exp_claim_id',
        'description',
        'category',
        'amount_minor',
        'expense_date',
        'receipt',
    ];

    protected $casts = [
        'exp_claim_id' => 'integer',
        'amount_minor' => 'integer',
        'expense_date' => 'date',
    ];

    public function claim(): BelongsTo
    {
        return $this->belongsTo(ExpClaim::class, 'exp_claim_id');
    }
}
