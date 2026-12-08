<?php

declare(strict_types=1);

namespace Database\Seeders;

use Database\Seeders\Concerns\EnsuresCompanyMirror;
use Database\Seeders\Tenant\BillSundryTypeSeeder;
use Ibiz\Modules\Accounting\Database\Seeders\AccountGroupSeeder;
use Ibiz\Modules\Accounting\Database\Seeders\AccountSeeder;
use Ibiz\Modules\Accounting\Database\Seeders\VoucherTypeSeeder;
use Ibiz\Modules\Billing\Database\Seeders\BillSundrySeeder;
use Ibiz\Modules\Inventory\Database\Seeders\InventorySeeder;
use Ibiz\Modules\Inventory\Database\Seeders\ItemTypeSeeder;
use Ibiz\Modules\Inventory\Database\Seeders\PriceTierSeeder;
use Ibiz\Modules\Inventory\Database\Seeders\TransactionTypeSeeder;
use Ibiz\Modules\Inventory\Database\Seeders\VariantAttributeSeeder;
use Ibiz\Modules\Inventory\Database\Seeders\VariantAttributeValueSeeder;
use Ibiz\Modules\Masters\Database\Seeders\MastersDatabaseSeeder;
use Ibiz\Modules\Purchase\Database\Seeders\PurchaseTypeSeeder;
use Ibiz\Modules\Sales\Database\Seeders\SalesDocumentTypeSeeder;
use Ibiz\Modules\Setup\Database\Seeders\CompanyUserSeeder;
use Illuminate\Database\Seeder;

/**
 * Seeds a single company's database. The company database is self-contained
 * (mirrors the tenant reference tables and all operational tables), so it
 * seeds the tenant-tier foundations the operational seeders need (roles,
 * permissions) followed by all operational reference data for that company.
 * Core reference data (the masters) is seeded BEFORE this seeder by
 * {@see MastersDatabaseSeeder}.
 */
class CompanyDatabaseSeeder extends Seeder
{
    use EnsuresCompanyMirror;

    /**
     * The seeder classes run after the masters, in dependency order.
     *
     * @var array<int, class-string<Seeder>>
     */
    public const SEEDERS = [
        RolePermissionSeeder::class,
        TransactionTypeSeeder::class,
        CompanyUserSeeder::class,
        AccountGroupSeeder::class,
        AccountSeeder::class,
        VoucherTypeSeeder::class,
        ItemTypeSeeder::class,
        PriceTierSeeder::class,
        VariantAttributeSeeder::class,
        VariantAttributeValueSeeder::class,
        InventorySeeder::class,
        SalesDocumentTypeSeeder::class,
        PurchaseTypeSeeder::class,
        BillSundryTypeSeeder::class,
        BillSundrySeeder::class,
    ];

    public function run(): void
    {
        $previousScopeDisabled = config('tenant.scope_disabled', false);
        config(['tenant.scope_disabled' => true]);

        try {
            // Idempotent: keeps standalone runs (tests, manual reseed) working
            // even though provisioning already seeded the mirror via masters.
            $this->ensureCompanyMirror();

            $this->call(self::SEEDERS);
        } finally {
            config(['tenant.scope_disabled' => $previousScopeDisabled]);
        }
    }
}
