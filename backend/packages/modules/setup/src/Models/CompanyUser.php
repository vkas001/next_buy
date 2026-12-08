<?php

namespace Ibiz\Modules\Setup\Models;

use App\Models\User;

/**
 * Employees of a company â€” the `users` table inside the company database
 * (ibiz_<tenant>_c<company_id>). Requires an active company context
 * (`resolve.tenant.scope`) to resolve its connection.
 */
class CompanyUser extends User
{
    protected $table = 'users';

    /**
     * Spatie guard for employees. The `api` auth guard's provider maps to
     * User::class (not this subclass), so Guard::getNames() would otherwise
     * return no matching guards and role/permission attachment would throw
     * GuardDoesNotMatch. Declaring the guard name fixes Spatie resolution.
     */
    protected $guard_name = 'api';

    /**
     * A mirror row represents a tenant management user inside the company DB
     * (token-only — see v2-management-company-access-design.md).
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'is_active',
        'can_manage_all_companies',
        'can_manage_all_branches',
        'management_user_id',
    ];

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'can_manage_all_branches' => 'boolean',
            'management_user_id' => 'integer',
        ]);
    }

    /**
     * True when this company-DB row mirrors a tenant management user rather
     * than a real employee account.
     */
    public function isManagementMirror(): bool
    {
        return $this->management_user_id !== null;
    }

    public function getMorphClass(): string
    {
        return User::class;
    }

    public function getConnectionName()
    {
        // An explicit connection override (e.g. ::on('company')) always wins â€”
        // the tiered guard resolves employee tokens with ::on('company')
        // before config('tenant.company_id') is set.
        if (isset($this->connection) && $this->connection !== null) {
            return $this->connection;
        }

        return config('tenant.company_id') !== null ? 'company' : parent::getConnectionName();
    }
}
