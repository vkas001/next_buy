<?php

namespace Ibiz\Modules\Setup\Database\Seeders;

use Ibiz\Modules\Setup\Models\CompanyUser;
use Illuminate\Database\Seeder;

/**
 * Seeds the demo company employee into the ACTIVE company database.
 *
 * Runs BEFORE the inventory/pricing seeders so rows that reference a creator
 * (`item_prices.created_by_user_id`, NOT NULL) have a valid user on a fresh
 * company DB. `TenantSeeder::seedCompanyUsers()` later finds this same row and
 * assigns the Super Admin role and company-specific name/email.
 */
class CompanyUserSeeder extends Seeder
{
    public function run(): void
    {
        CompanyUser::on('company')->firstOrCreate(
            ['username' => 'employee'],
            [
                'name' => 'Employee',
                'email' => 'employee@company.test',
                // Plaintext — hashed once by the CompanyUser `hashed` cast.
                'password' => 'password123',
                'is_active' => true,
                'can_manage_all_branches' => true,
            ],
        );
    }
}
