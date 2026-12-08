<?php

declare(strict_types=1);

namespace Ibiz\Modules\GamingZone\Models;

use App\Traits\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A gaming-zone member. The party link is a soft reference; `balance_minor`
 * is only mutated server-side by top-up and session debit.
 */
class GzMember extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    protected $fillable = [
        'party_profile_id',
        'membership_no',
        'name',
        'balance_minor',
        'is_active',
    ];

    protected $casts = [
        'party_profile_id' => 'integer',
        'balance_minor' => 'integer',
        'is_active' => 'boolean',
    ];

    public function sessions(): HasMany
    {
        return $this->hasMany(GzSession::class, 'member_id');
    }
}
