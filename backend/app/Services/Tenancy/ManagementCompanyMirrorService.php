<?php

declare(strict_types=1);

namespace App\Services\Tenancy;

use App\Models\User;
use App\Services\Auth\SessionService;
use Ibiz\Modules\Setup\Models\CompanyUser;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Throwable;

/**
 * Maintains the company-DB mirror identity for a tenant management user.
 *
 * A management user holds a `company_assignments` row (tenant DB) per company.
 * To let company-tier routes evaluate company-DB RBAC — instead of a transient
 * tenant role bound per request — each assignment is mirrored as a token-only
 * `CompanyUser` row inside that company database.
 *
 * See `ibiz_docs_v2/v2-management-company-access-design.md`.
 */
class ManagementCompanyMirrorService
{
    public function __construct(
        protected CompanyDatabaseManager $companyDatabaseManager,
    ) {}

    /**
     * Ensure the mirror for a management user/company exists and carries the
     * company role matching the assignment. Activates the company connection
     * as a side effect — the caller decides whether to keep it active.
     *
     * @throws Throwable when the company database cannot be activated.
     */
    public function ensure(
        User $managementUser,
        int $companyId,
        ?string $tenantId = null,
        ?Role $tenantRole = null,
    ): CompanyUser {
        $tenantId ??= tenancy()->tenant?->id;

        $this->companyDatabaseManager->setCompanyConnection($companyId, $tenantId);
        config(['tenant.company_id' => $companyId]);

        $mirror = CompanyUser::on('company')
            ->where('management_user_id', $managementUser->id)
            ->first();

        $isNew = $mirror === null;
        $mirror ??= new CompanyUser(['management_user_id' => $managementUser->id]);
        $mirror->setConnection('company');

        $mirror->name = (string) $managementUser->name;
        $mirror->is_active = (bool) ($managementUser->is_active ?? true);
        $mirror->can_manage_all_branches = true;

        if ($isNew) {
            // Plaintext handed to the `hashed` cast; never disclosed. Mirrors
            // are token-only and rejected by the password login flow.
            $mirror->password = bin2hex(random_bytes(32));
            $mirror->username = $this->uniqueUsername((int) $managementUser->id);
            $mirror->email = $this->uniqueEmail($managementUser->email, (int) $managementUser->id);
        }

        $mirror->save();

        $this->syncRole($mirror, $tenantRole ?? $managementUser->companyRole($companyId));

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $mirror;
    }

    /**
     * Ensure a mirror for every company assignment the user currently holds.
     * Failures are logged per company so one unreachable database does not
     * abort the rest.
     */
    public function syncAssignments(User $managementUser, ?string $tenantId = null): void
    {
        $managementUser->load('companyAssignments.role');
        $tenantId ??= tenancy()->tenant?->id;

        foreach ($managementUser->companyAssignments as $assignment) {
            try {
                $this->ensure(
                    $managementUser,
                    (int) $assignment->company_id,
                    $tenantId,
                    $assignment->role,
                );
            } catch (Throwable $e) {
                Log::warning('Failed to sync management-user company mirror', [
                    'user_id' => $managementUser->id,
                    'company_id' => $assignment->company_id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * Disable the mirror and revoke its company-realm sessions (used when an
     * assignment is revoked or the management user is deactivated).
     */
    public function disable(User $managementUser, int $companyId, ?string $tenantId = null): void
    {
        $tenantId ??= tenancy()->tenant?->id;

        try {
            $this->companyDatabaseManager->setCompanyConnection($companyId, $tenantId);
            config(['tenant.company_id' => $companyId]);

            $mirror = CompanyUser::on('company')
                ->where('management_user_id', $managementUser->id)
                ->first();

            if ($mirror === null) {
                return;
            }

            $mirror->update(['is_active' => false]);

            app(SessionService::class)->revokeAllForUser(
                (int) $mirror->id,
                $tenantId,
                false,
                $companyId,
            );
        } catch (Throwable $e) {
            Log::warning('Failed to disable management-user company mirror', [
                'user_id' => $managementUser->id,
                'company_id' => $companyId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Disable the mirror for every company assignment the user holds.
     */
    public function disableAll(User $managementUser, ?string $tenantId = null): void
    {
        $managementUser->load('companyAssignments');
        $tenantId ??= tenancy()->tenant?->id;

        foreach ($managementUser->companyAssignments as $assignment) {
            $this->disable($managementUser, (int) $assignment->company_id, $tenantId);
        }
    }

    /**
     * Map the assignment's tenant role onto the company DB by name. Role names
     * are identical across tiers (both run RolePermissionSeeder), so the name
     * is the stable key. A missing role is created with no permissions rather
     * than silently escalating to Super Admin.
     */
    protected function syncRole(CompanyUser $mirror, ?Role $tenantRole): void
    {
        if ($tenantRole === null) {
            return;
        }

        $companyRole = Role::on('company')
            ->where('name', $tenantRole->name)
            ->where('guard_name', 'api')
            ->first();

        if ($companyRole === null) {
            Log::warning('Company role missing for management-user mirror; created without permissions', [
                'role' => $tenantRole->name,
                'company_user_id' => $mirror->id,
            ]);

            $companyRole = Role::on('company')->create([
                'name' => $tenantRole->name,
                'guard_name' => 'api',
            ]);
        }

        $mirror->syncRoles([$companyRole]);
    }

    /**
     * Deterministic, collision-free username inside the company database.
     */
    protected function uniqueUsername(int $managementUserId): string
    {
        $base = 'management_'.$managementUserId;
        $candidate = $base;
        $suffix = 2;

        while (CompanyUser::on('company')->where('username', $candidate)->exists()) {
            $candidate = $base.'_'.$suffix;
            $suffix++;
        }

        return $candidate;
    }

    /**
     * Reuse the tenant email only when it is free in the company DB; otherwise
     * leave it null (email is nullable+unique there).
     */
    protected function uniqueEmail(?string $email, int $managementUserId): ?string
    {
        if ($email === null || $email === '') {
            return null;
        }

        $taken = CompanyUser::on('company')
            ->where('email', $email)
            ->where(function ($query) use ($managementUserId) {
                $query->whereNull('management_user_id')
                    ->orWhere('management_user_id', '!=', $managementUserId);
            })
            ->exists();

        return $taken ? null : $email;
    }
}
