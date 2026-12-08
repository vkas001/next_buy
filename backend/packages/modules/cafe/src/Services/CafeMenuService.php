<?php

declare(strict_types=1);

namespace Ibiz\Modules\Cafe\Services;

use Ibiz\Modules\Cafe\Models\CafeMenuItem;
use Ibiz\Modules\Cafe\Models\CafeModifier;
use Illuminate\Validation\ValidationException;

/**
 * Resolves a menu selection (menu item + chosen modifiers) into the
 * server-authoritative line price. The base price lives on the menu item and
 * each modifier contributes a signed delta; the client never asserts a price.
 */
class CafeMenuService
{
    /**
     * Resolve a line's selection.
     *
     * When a menu item is chosen its base price and the selected modifiers'
     * deltas own the unit price (any client unit price is ignored). Without a
     * menu item the line is ad-hoc and keeps the typed price.
     *
     * @param  array<int, int|string>  $modifierIds
     * @return array{item_id: int|null, menu_item_id: int|null, description: string|null, base_price_minor: int, unit_price_minor: int, modifiers: array<int, array{modifier_id: int, name: string, price_delta_minor: int}>}
     */
    public function resolveLineSelection(
        ?int $menuItemId,
        array $modifierIds,
        ?int $fallbackItemId,
        ?string $fallbackDescription,
        int $fallbackUnitPrice,
    ): array {
        if ($menuItemId === null) {
            return [
                'item_id' => $fallbackItemId,
                'menu_item_id' => null,
                'description' => $fallbackDescription,
                'base_price_minor' => $fallbackUnitPrice,
                'unit_price_minor' => $fallbackUnitPrice,
                'modifiers' => [],
            ];
        }

        $menuItem = CafeMenuItem::query()->whereKey($menuItemId)->first();

        if ($menuItem === null || ! $menuItem->is_active) {
            throw ValidationException::withMessages([
                'menu_item_id' => ['The selected menu item is not available.'],
            ]);
        }

        $allowedGroupIds = $menuItem->modifierGroups()->pluck('cafe_modifier_groups.id')->all();
        $snapshots = [];
        $delta = 0;

        if ($modifierIds !== []) {
            $modifiers = CafeModifier::query()
                ->whereIn('id', array_map('intval', $modifierIds))
                ->get()
                ->keyBy('id');

            foreach (array_map('intval', $modifierIds) as $modifierId) {
                $modifier = $modifiers->get($modifierId);

                if ($modifier === null || ! $modifier->is_active) {
                    throw ValidationException::withMessages([
                        'modifiers' => ["Modifier {$modifierId} is not available."],
                    ]);
                }

                if (! in_array((int) $modifier->modifier_group_id, $allowedGroupIds, true)) {
                    throw ValidationException::withMessages([
                        'modifiers' => ["Modifier '{$modifier->name}' is not available for this item."],
                    ]);
                }

                $delta += (int) $modifier->price_delta_minor;
                $snapshots[] = [
                    'modifier_id' => (int) $modifier->id,
                    'name' => $modifier->name,
                    'price_delta_minor' => (int) $modifier->price_delta_minor,
                ];
            }
        }

        return [
            'item_id' => $menuItem->item_id !== null ? (int) $menuItem->item_id : null,
            'menu_item_id' => (int) $menuItem->id,
            'description' => $fallbackDescription ?? $menuItem->name,
            'base_price_minor' => (int) $menuItem->base_price_minor,
            'unit_price_minor' => (int) $menuItem->base_price_minor + $delta,
            'modifiers' => $snapshots,
        ];
    }
}
