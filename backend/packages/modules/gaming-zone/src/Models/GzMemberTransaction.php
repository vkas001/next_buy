<?php

declare(strict_types=1);

namespace Ibiz\Modules\GamingZone\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A prepaid-balance movement for a gaming-zone member: a `topup` (cash in,
 * liability up) or a `debit` (a session consuming the balance, liability down).
 * The member's balance is the running result of these rows.
 */
class GzMemberTransaction extends Model
{
    use CompanyScoped;

    public const TYPE_TOPUP = 'topup';

    public const TYPE_DEBIT = 'debit';

    protected $fillable = [
        'member_id',
        'type',
        'amount_minor',
        'balance_after_minor',
        'session_id',
        'reference',
    ];

    protected $casts = [
        'member_id' => 'integer',
        'amount_minor' => 'integer',
        'balance_after_minor' => 'integer',
        'session_id' => 'integer',
    ];

    public function member(): BelongsTo
    {
        return $this->belongsTo(GzMember::class, 'member_id');
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(GzSession::class, 'session_id');
    }
}
