<?php

namespace Database\Seeders\Tenant;

use Ibiz\Modules\Accounting\Database\Seeders\AccountGroupSeeder;
use Ibiz\Modules\Accounting\Database\Seeders\AccountSeeder;
use Ibiz\Modules\Accounting\Database\Seeders\VoucherTypeSeeder;
use Ibiz\Modules\Billing\Database\Seeders\BillSundrySeeder;
use Ibiz\Modules\Billing\Database\Seeders\DiscountStructureSeeder;
use Ibiz\Modules\Inventory\Database\Seeders\ItemGroupSeeder;
use Ibiz\Modules\Inventory\Database\Seeders\UnitSeeder;
use Ibiz\Modules\Masters\Database\Seeders\TaxCategorySeeder;
use Ibiz\Modules\Setup\Database\Seeders\TaxSettingSeeder;
use Illuminate\Database\Seeder;

class MasterSeeder extends Seeder
{
    public function run(): void
    {
        SeedReport::reset();

        $this->call([
            TaxSettingSeeder::class,
            AccountGroupSeeder::class,
            AccountSeeder::class,
            TaxCategorySeeder::class,
            VoucherTypeSeeder::class,
            PurchaseTypeSeeder::class,
            BillSundrySeeder::class,
            DiscountStructureSeeder::class,
            UnitSeeder::class,
            ItemGroupSeeder::class,
        ]);

        $summary = SeedReport::snapshot();
        $this->command?->info('MasterSeeder completed.');
        $this->command?->line('Seeded tables: '.(empty($summary['seeded_tables']) ? '-' : implode(', ', $summary['seeded_tables'])));
        $this->command?->line('Skipped tables (missing): '.(empty($summary['missing_tables']) ? '-' : implode(', ', $summary['missing_tables'])));
        $this->command?->line('Skipped columns (missing): '.(empty($summary['missing_columns']) ? '-' : implode(', ', $summary['missing_columns'])));
    }
}
