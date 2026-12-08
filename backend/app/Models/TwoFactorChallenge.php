<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A single-use, short-lived email-OTP challenge issued during login or when
 * enabling 2FA. Lives on the central connection (like `user_sessions`) so
 * both central and tenant logins share one verification store.
 */
class TwoFactorChallenge extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'tenant_id',
        'token',
        'code_hash',
        'ip_address',
        'user_agent',
        'expires_at',
        'consumed_at',
    ];

    /**
     * Challenges always live in the central database (like `user_sessions`),
     * regardless of the current tenant or company context.
     *
     * @return string|null
     */
    public function getConnectionName()
    {
        return config('passport.connection');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
        ];
    }
}
