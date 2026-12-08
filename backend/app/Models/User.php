<?php

namespace App\Models;

use App\Notifications\ResetPassword;
use App\Traits\TenantScoped;
use Database\Factories\UserFactory;
use Ibiz\Modules\Setup\Models\BranchAssignment;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Passport\HasApiTokens;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    /** @use HasFactory<UserFactory> */
    use TenantScoped;

    public function getConnectionName()
    {
        return tenancy()->initialized ? 'tenant' : null;
    }

    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'is_active',
        'can_manage_all_companies',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'two_factor_enabled' => 'boolean',
            'two_factor_confirmed_at' => 'datetime',
            'can_manage_all_companies' => 'boolean',
        ];
    }

    /**
     * Management users: per-company assignments with a Spatie role each.
     * Lives in the tenant database.
     *
     * The FK is pinned to `user_id` explicitly â€” Eloquent would otherwise
     * infer it from the concrete class name, which on a CompanyUser (extends
     * User) becomes the non-existent `company_user_id` column.
     */
    public function companyAssignments(): HasMany
    {
        return $this->hasMany(CompanyAssignment::class, 'user_id');
    }

    /**
     * Resolve the Spatie role the user holds for a specific company
     * (via company_assignments). Returns null when unassigned.
     */
    public function companyRole(int $companyId): ?Role
    {
        $assignment = $this->companyAssignments()
            ->where('company_id', $companyId)
            ->first();

        return $assignment?->role()->first();
    }

    public function hasCompanyAssignment(int $companyId): bool
    {
        if ($this->can_manage_all_companies) {
            return true;
        }

        return $this->companyAssignments()
            ->where('company_id', $companyId)
            ->exists();
    }

    /**
     * Employees (company DB): branch allowlist. When can_manage_all_branches
     * is true this relation is ignored entirely.
     */
    public function branchAssignments(): HasMany
    {
        // Explicit foreign key: the pivot column is `user_id`, not the
        // Eloquent-inferred `company_user_id` (BranchAssignment::class).
        return $this->hasMany(BranchAssignment::class, 'user_id');
    }

    public function hasBranchAccess(int $branchId): bool
    {
        if ($this->can_manage_all_branches) {
            return true;
        }

        // Least privilege: an employee without assignments can operate in
        // no branch until the admin assigns at least one.
        return $this->branchAssignments()
            ->where('branch_id', $branchId)
            ->exists();
    }

    public function sendPasswordResetNotification($token)
    {
        $this->notify(new ResetPassword($token));
    }
}
