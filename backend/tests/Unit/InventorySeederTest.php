<?php

declare(strict_types=1);

namespace Tests\Unit;

use Ibiz\Modules\Inventory\Database\Seeders\BrandSeeder;
use Ibiz\Modules\Inventory\Database\Seeders\InventorySeeder;
use Ibiz\Modules\Inventory\Database\Seeders\ItemGroupSeeder;
use Ibiz\Modules\Inventory\Database\Seeders\ItemSeeder;
use Ibiz\Modules\Inventory\Database\Seeders\ItemVariantSeeder;
use PHPUnit\Framework\TestCase;

/**
 * Guards the inventory demo catalogue and the variant seeding wiring.
 */
class InventorySeederTest extends TestCase
{
    public function test_item_catalogue_seeds_around_twenty_items(): void
    {
        $this->assertCount(20, ItemSeeder::ITEMS);
    }

    public function test_item_codes_and_names_are_unique(): void
    {
        $codes = array_column(ItemSeeder::ITEMS, 'code');
        $names = array_column(ItemSeeder::ITEMS, 'name');

        $this->assertCount(count($codes), array_unique($codes), 'Item codes must be unique (upsert key).');
        $this->assertCount(count($names), array_unique($names), 'Item names must be unique (unique index).');
    }

    public function test_variant_items_define_at_least_one_axis(): void
    {
        $this->assertNotEmpty(ItemVariantSeeder::VARIANT_ITEMS);

        foreach (ItemVariantSeeder::VARIANT_ITEMS as $item) {
            $this->assertNotEmpty($item['axes'], "Variant item [{$item['code']}] must declare at least one axis.");
        }
    }

    public function test_inventory_orchestrator_runs_item_and_variant_seeders(): void
    {
        $this->assertContains(ItemSeeder::class, InventorySeeder::SEEDERS);
        $this->assertContains(ItemVariantSeeder::class, InventorySeeder::SEEDERS);
    }

    public function test_brands_are_seeded_before_items_and_items_reference_them(): void
    {
        $this->assertNotEmpty(BrandSeeder::BRANDS);

        $brandCodes = array_column(BrandSeeder::BRANDS, 'code');
        $this->assertCount(count($brandCodes), array_unique($brandCodes), 'Brand codes must be unique (upsert key).');

        foreach (ItemSeeder::ITEMS as $item) {
            $this->assertContains($item['brand'], $brandCodes, "Item [{$item['code']}] must reference a seeded brand.");
        }

        $this->assertContains(BrandSeeder::class, InventorySeeder::SEEDERS);
        $this->assertLessThan(
            array_search(ItemSeeder::class, InventorySeeder::SEEDERS, true),
            array_search(BrandSeeder::class, InventorySeeder::SEEDERS, true),
            'BrandSeeder must run before ItemSeeder so brand_id resolves.',
        );
    }

    public function test_item_groups_are_seeded_before_items_and_items_reference_them(): void
    {
        $this->assertNotEmpty(ItemGroupSeeder::GROUPS);

        $groupCodes = array_column(ItemGroupSeeder::GROUPS, 'code');
        $this->assertCount(count($groupCodes), array_unique($groupCodes), 'Item group codes must be unique (upsert key).');

        foreach (ItemGroupSeeder::GROUPS as $group) {
            if ($group['parent'] !== null) {
                $this->assertContains($group['parent'], $groupCodes, "Parent [{$group['parent']}] must be a seeded group.");
            }
        }

        foreach (ItemSeeder::ITEMS as $item) {
            $this->assertContains($item['group'], $groupCodes, "Item [{$item['code']}] must reference a seeded group.");
        }

        $this->assertContains(ItemGroupSeeder::class, InventorySeeder::SEEDERS);
        $this->assertLessThan(
            array_search(ItemSeeder::class, InventorySeeder::SEEDERS, true),
            array_search(ItemGroupSeeder::class, InventorySeeder::SEEDERS, true),
            'ItemGroupSeeder must run before ItemSeeder so item_group_id resolves.',
        );
    }
}
