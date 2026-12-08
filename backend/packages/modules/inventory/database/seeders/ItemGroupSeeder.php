<?php

namespace Ibiz\Modules\Inventory\Database\Seeders;

use Ibiz\Modules\Inventory\Models\Item\ItemGroup;
use Ibiz\Modules\Masters\Models\TaxCategory;
use Illuminate\Database\Seeder;

/**
 * Seeds the canonical item-group tree into the ACTIVE company database and
 * links each group to its default tax category (by name).
 *
 * Keyed by code; idempotent. Seeds one company DB, so it uses
 * `ItemGroup::on('company')` rather than the legacy per-company loop.
 */
class ItemGroupSeeder extends Seeder
{
    /**
     * @var array<int, array{code: string, name: string, parent: string|null, tax: string, is_primary?: bool, is_default?: bool}>
     */
    public const GROUPS = [
        ['code' => 'GOODS', 'name' => 'Goods', 'parent' => null, 'tax' => 'VAT 13%', 'is_primary' => true, 'is_default' => true],
        ['code' => 'GOODS_GENERAL', 'name' => 'General Items', 'parent' => 'GOODS', 'tax' => 'VAT 13%'],
        ['code' => 'GOODS_FOOD', 'name' => 'Food Items', 'parent' => 'GOODS', 'tax' => 'VAT 13%'],
        ['code' => 'GOODS_ELECTRONICS', 'name' => 'Electronics', 'parent' => 'GOODS', 'tax' => 'VAT 13%'],
        ['code' => 'GOODS_PERSONAL_CARE', 'name' => 'Personal Care', 'parent' => 'GOODS', 'tax' => 'VAT 13%'],
        ['code' => 'GOODS_STATIONERY', 'name' => 'Stationery', 'parent' => 'GOODS', 'tax' => 'VAT 13%'],
        ['code' => 'SERVICES', 'name' => 'Services', 'parent' => null, 'tax' => 'Service VAT', 'is_primary' => true],
        ['code' => 'RAW_MATERIALS', 'name' => 'Raw Materials', 'parent' => null, 'tax' => 'VAT 13%'],
        ['code' => 'PACKAGING', 'name' => 'Packaging Materials', 'parent' => null, 'tax' => 'VAT 13%'],
    ];

    public function run(): void
    {
        $taxCategoryIds = TaxCategory::on('company')->pluck('id', 'name');
        $groupIds = [];

        foreach (self::GROUPS as $order => $group) {
            $parentId = $group['parent'] !== null ? ($groupIds[$group['parent']] ?? null) : null;

            $groupIds[$group['code']] = ItemGroup::on('company')->updateOrCreate(
                ['code' => $group['code']],
                [
                    'name' => $group['name'],
                    'alias' => $group['name'],
                    'print_name' => $group['name'],
                    'parent_id' => $parentId,
                    'depth' => $parentId !== null ? 1 : 0,
                    'display_order' => $order,
                    'tax_category_id' => $taxCategoryIds[$group['tax']] ?? null,
                    'is_primary' => $group['is_primary'] ?? false,
                    'is_default' => $group['is_default'] ?? false,
                    'is_active' => true,
                ],
            )->id;
        }
    }
}
