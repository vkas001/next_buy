<?php

namespace Ibiz\Modules\Masters\Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Seeds the core reference data ("masters") of a company database:
 * currencies, per-company currency settings, tax categories, payment methods,
 * cash denominations, lookup values, document templates and document number
 * sequences. Runs FIRST during company provisioning
 * (see CompanyDatabaseManager::seed) so every dependent seeder in
 * Database\Seeders\CompanyDatabaseSeeder finds its FK targets.
 *
 * Stock transaction types are owned by the inventory module and voucher types
 * by the accounting module — both are seeded by CompanyDatabaseSeeder.
 *
 * Company DBs are isolated per company and these tables carry no company_id
 * column, so each seeder writes to the already-activated `company`
 * connection (config('tenant.company_id') is set by the provisioning flow) —
 * none of them iterate the tenant-only `companies` table.
 */
class MastersDatabaseSeeder extends Seeder
{
    /**
     * The seeder classes that make up the masters module, in dependency order.
     *
     * @var array<int, class-string<Seeder>>
     */
    public const SEEDERS = [
        CurrencySeeder::class,
        CompanyCurrencySettingSeeder::class,
        TaxCategorySeeder::class,
        PaymentMethodSeeder::class,
        CashDenominationSeeder::class,
        LookupValueSeeder::class,
        DocumentTemplateSeeder::class,
        NumberingTypeSeeder::class,
    ];

    public function run(): void
    {
        $previousScopeDisabled = config('tenant.scope_disabled', false);
        config(['tenant.scope_disabled' => true]);

        try {
            $this->call(self::SEEDERS);
        } finally {
            config(['tenant.scope_disabled' => $previousScopeDisabled]);
        }
    }
}
