<?php

namespace App\Models;

/**
 * Central/platform user model.
 * Always connects to the central database — never switches to tenant.
 * Used by central auth provider for superadmin/platform authentication.
 */
class CentralUser extends User
{
    /**
     * Central admins live in the `users` table (same table as tenant users,
     * different database). Without an explicit table Eloquent would derive
     * `central_users` from the class name.
     */
    protected $table = 'users';

    /**
     * Role/permission pivots are stored against `App\Models\User` (the model the
     * seeder uses). Resolve the morph class as the parent `User` so lookups and
     * syncs hit the same pivot rows.
     */
    public function getMorphClass(): string
    {
        return User::class;
    }

    /**
     * Always use the central database connection.
     * Do NOT inherit the dynamic connection switching from User.
     */
    public function getConnectionName()
    {
        return 'central';
    }
}
