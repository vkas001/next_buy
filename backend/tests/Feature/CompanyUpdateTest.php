<?php

namespace Tests\Feature;

use App\Models\Company;
use Spatie\Permission\Models\Permission;
use Tests\TenantTestCase;

/**
 * Edit (PUT) of a company — regression for "Attempt to read property \"id\"
 * on string" in UpdateCompanyRequest::rules() (the {company} route param is a
 * bare id string; it used to be read as `->route('company')->id`).
 *
 * Runs against the sqlite tenant DB via TenantTestCase (companies are
 * tenant-tier, unlike branches which live in per-company MySQL DBs).
 */
class CompanyUpdateTest extends TenantTestCase
{
    public function test_company_update_flows(): void
    {
        // UpdateCompanyRequest::authorize() gates on the Super Admin roles or
        // the legacy `companies:manage` permission — grant it for the PUTs.
        $this->withinTenant(function () {
            Permission::firstOrCreate(['name' => 'companies:manage', 'guard_name' => 'api']);
            $this->managementUser->givePermissionTo('companies:manage');
        });

        // Self-name update keeps the row → 200 (the regression path: the
        // unique rule must ignore the current company by its string route id).
        $this->actingAsManagementUser()
            ->putJson('/api/tenant/companies/'.$this->company->id, ['name' => 'Test Company'])
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'Test Company');

        // A fresh rename succeeds.
        $this->actingAsManagementUser()
            ->putJson('/api/tenant/companies/'.$this->company->id, ['name' => 'Renamed Co'])
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'Renamed Co');

        // Renaming onto another company's existing name → 422.
        $otherId = $this->withinTenant(function () {
            return Company::create([
                'name' => 'Other Co',
                'date_type' => 'AD',
            ])->id;
        });

        $this->actingAsManagementUser()
            ->putJson('/api/tenant/companies/'.$this->company->id, ['name' => 'Other Co'])
            ->assertStatus(422)
            ->assertJsonPath('errors.name.0', 'The name has already been taken.');

        // The rename target is unaffected, and the row still exists.
        $this->withinTenant(function () use ($otherId) {
            $this->assertDatabaseHas('companies', ['id' => $this->company->id, 'name' => 'Renamed Co']);
            $this->assertDatabaseHas('companies', ['id' => $otherId, 'name' => 'Other Co']);
        });
    }
}
