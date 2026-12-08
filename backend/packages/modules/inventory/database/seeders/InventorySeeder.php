<?php

namespace Ibiz\Modules\Inventory\Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Inventory-domain orchestrator. Seeded after ItemTypeSeeder/PriceTierSeeder
 * during company provisioning; runs each inventory reference seeder in
 * dependency order.
 *
 * Canonical stock transaction types are owned by the inventory module but are
 * seeded earlier by CompanyDatabaseSeeder via TransactionTypeSeeder.
 */
class InventorySeeder extends Seeder
{
    /**
     * @var array<int, class-string<Seeder>>
     */
    public const SEEDERS = [
        BrandSeeder::class,
        ItemGroupSeeder::class,
        ItemSeeder::class,
        ItemVariantSeeder::class,
        ItemVariantAttributeSeeder::class,
        ItemVariantAttributeValueSeeder::class,
        ItemUnitSeeder::class,
        PriceListSeeder::class,
        ItemPriceSeeder::class,
    ];

    public function run(): void
    {
        $this->call(self::SEEDERS);
    }
}
