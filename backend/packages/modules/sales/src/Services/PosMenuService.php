<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Services;

use Illuminate\Support\Facades\DB;

/**
 * The POS "menu" (sellable catalogue) for the active company: active items with
 * a resolved sale price, tax category, and their main unit. This is the read
 * model an external or themed POS client renders; the backend stays
 * authoritative for price/tax.
 *
 * Prices come from `item_prices` — the lowest-priority-number active price per
 * item in the requested tier (default: the first active tier).
 *
 * Every returned entry carries `item_unit_id` (the item's active main unit),
 * because `items[].item_unit_id` is required by `StoreSalesDocumentRequest`.
 * Items lacking an active main unit are omitted: the client must not offer an
 * item it cannot submit.
 */
class PosMenuService
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function build(?int $priceTierId = null, ?int $branchId = null, ?string $search = null): array
    {
        $items = DB::connection('company')
            ->table('items')
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->when($search, fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$search}%")
                ->orWhere('code', 'like', "%{$search}%")))
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'alias', 'tax_category_id', 'item_group_id', 'track_inventory']);

        if ($items->isEmpty()) {
            return [];
        }

        $itemIds = $items->pluck('id')->all();

        // Best active sale price per item (lowest priority number wins).
        $prices = DB::connection('company')
            ->table('item_prices')
            ->whereIn('item_id', $itemIds)
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->when($priceTierId, fn ($q) => $q->where('price_tier_id', $priceTierId))
            ->orderBy('priority')
            ->orderByDesc('id')
            ->get(['item_id', 'price_tier_id', 'sale_price', 'mrp', 'is_tax_inclusive', 'tax_category_id'])
            ->groupBy('item_id')
            ->map(fn ($group) => $group->first());

        // The main unit per item. `items[].item_unit_id` is REQUIRED by
        // StoreSalesDocumentRequest, so an item with no active main unit cannot
        // be rung up and is dropped from the menu rather than offered and
        // rejected at checkout.
        $units = DB::connection('company')
            ->table('item_units')
            ->whereIn('item_id', $itemIds)
            ->where('is_main', true)
            ->where('is_active', true)
            ->orderByDesc('id')
            ->get(['id', 'item_id', 'name', 'short_name', 'conversion_factor'])
            ->groupBy('item_id')
            ->map(fn ($group) => $group->first());

        return $items->map(function ($item) use ($prices, $units): ?array {
            $price = $prices[$item->id] ?? null;
            $unit = $units[$item->id] ?? null;

            if ($unit === null) {
                return null;
            }

            return [
                'item_id' => $item->id,
                'name' => $item->name,
                'code' => $item->code,
                'alias' => $item->alias,
                'item_group_id' => $item->item_group_id,
                'tax_category_id' => $price->tax_category_id ?? $item->tax_category_id,
                'track_inventory' => (bool) $item->track_inventory,
                'sale_price_minor' => (int) ($price->sale_price ?? 0),
                'mrp_minor' => (int) ($price->mrp ?? 0),
                'is_tax_inclusive' => (bool) ($price->is_tax_inclusive ?? false),
                // The unit the client must send back on every cart line.
                'item_unit_id' => (int) $unit->id,
                'unit_name' => $unit->name,
                'unit_short_name' => $unit->short_name,
                'unit_conversion_factor' => (string) $unit->conversion_factor,
            ];
        })->filter()->values()->all();
    }
}
