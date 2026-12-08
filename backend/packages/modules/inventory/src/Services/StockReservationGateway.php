<?php

declare(strict_types=1);

namespace Ibiz\Modules\Inventory\Services;

use Ibiz\Contracts\Interfaces\ReserveStock;

/**
 * Adapter exposing the inventory reservation lifecycle through the
 * `ReserveStock` composition contract so verticals/packs can move stock
 * without depending on inventory internals.
 */
class StockReservationGateway implements ReserveStock
{
    public function __construct(
        private readonly StockReservationService $reservations,
    ) {}

    public function reserve(
        string $companyId,
        int|string $itemId,
        string $quantity,
        string $direction = 'reserve',
        array $context = [],
    ): array {
        $referenceType = (string) ($context['reference_type'] ?? 'integration');
        $referenceId = (int) ($context['reference_id'] ?? 0);
        $branchId = isset($context['branch_id']) ? (int) $context['branch_id'] : null;
        $userId = isset($context['user_id']) ? (int) $context['user_id'] : null;

        $line = [
            'item_id' => (int) $itemId,
            'quantity' => (float) $quantity,
        ];

        if (isset($context['item_unit_id'])) {
            $line['item_unit_id'] = (int) $context['item_unit_id'];
        }

        if ($direction === 'issue') {
            // Consuming a reservation on outbound post is handled by
            // StockMovementService; the contract's reserve path records the
            // reservation that the movement later consumes.
            $this->reservations->reserve([$line], $referenceType, $referenceId, $branchId, $userId);
        } else {
            $this->reservations->reserve([$line], $referenceType, $referenceId, $branchId, $userId);
        }

        return [
            'company_id' => $companyId,
            'item_id' => (int) $itemId,
            'quantity' => $quantity,
            'direction' => $direction,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
        ];
    }
}
