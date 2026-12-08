<?php

namespace App\Services\Auth;

use App\Models\Company;
use App\Models\User;
use Spatie\Permission\Models\Role;

/**
 * Active companies an authenticated management user may enter, with the
 * Spatie role held in each (via company_assignments). Shared by the login,
 * confirm-session, and 2FA-verify responses so all three return the same
 * contract.
 */
class AssignedCompaniesResolver
{
    /**
     * Active companies the authenticated management user may enter, with the
     * role held in each. Tenant owners bypass assignments and may enter every
     * active company as Super Admin.
     *
     * @return array<int, array{id: int, name: string, role_id: int|null, role: string}>
     */
    public function forUser(User $user): array
    {
        if (! tenancy()->initialized) {
            return [];
        }

        if ($user->can_manage_all_companies) {
            $superAdmin = Role::query()->where('name', 'Super Admin')->first();

            return Company::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (Company $company) => [
                    'id' => $company->id,
                    'name' => $company->name,
                    'role_id' => $superAdmin?->id,
                    'role' => 'Super Admin',
                ])
                ->values()
                ->all();
        }

        return $user->companyAssignments()
            ->join('companies', 'companies.id', '=', 'company_assignments.company_id')
            ->join('roles', 'roles.id', '=', 'company_assignments.role_id')
            ->where('companies.is_active', true)
            ->orderBy('companies.name')
            ->get([
                'company_assignments.company_id as id',
                'companies.name',
                'company_assignments.role_id',
                'roles.name as role',
            ])
            ->map(fn ($row) => [
                'id' => (int) $row->id,
                'name' => $row->name,
                'role_id' => (int) $row->role_id,
                'role' => $row->role,
            ])
            ->values()
            ->all();
    }
}
