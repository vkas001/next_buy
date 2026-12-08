<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tracks a single active login session per (user, tenant) realm.
 *
 * Sessions always live in the central database, regardless of whether the
 * authenticated user belongs to the central realm or a tenant realm. The
 * unique index on `current_key` enforces that at most one row per
 * (user, tenant) holds `is_current = true`.
 */
class UserSession extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'tenant_id',
        'company_id',
        'token_id',
        'device_label',
        'ip_address',
        'user_agent',
        'last_active_at',
        'is_current',
        'expires_at',
        'superseded_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'is_current' => 'boolean',
            'last_active_at' => 'datetime',
            'expires_at' => 'datetime',
            'superseded_at' => 'datetime',
        ];
    }

    /**
     * Sessions always live in the central database, regardless of the
     * current tenant or company context.
     *
     * @return string|null
     */
    public function getConnectionName()
    {
        return config('passport.connection');
    }

    /**
     * The authenticated user that owns the session.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Scope the query to sessions for a company (NULL = cross-company/management).
     *
     * @param  Builder<UserSession>  $query
     * @return Builder<UserSession>
     */
    public function scopeForCompany(Builder $query, ?int $companyId): Builder
    {
        if ($companyId === null) {
            return $query->whereNull('company_id');
        }

        return $query->where('company_id', $companyId);
    }

    /**
     * Scope the query to the active (non-superseded) sessions only.
     *
     * @param  Builder<UserSession>  $query
     * @return Builder<UserSession>
     */
    public function scopeCurrent(Builder $query): Builder
    {
        return $query->where('is_current', true);
    }

    /**
     * Scope the query to a single realm: a NULL tenant id means the central realm.
     *
     * @param  Builder<UserSession>  $query
     * @return Builder<UserSession>
     */
    public function scopeForTenant(Builder $query, ?string $tenantId): Builder
    {
        if ($tenantId === null) {
            return $query->whereNull('tenant_id');
        }

        return $query->where('tenant_id', $tenantId);
    }

    /**
     * Scope the query to sessions owned by the given user.
     *
     * @param  Builder<UserSession>  $query
     * @return Builder<UserSession>
     */
    public function scopeForUser(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }
}
