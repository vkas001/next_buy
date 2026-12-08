<?php

declare(strict_types=1);

namespace Ibiz\Modules\Cafe\Services;

use Ibiz\Modules\Cafe\Models\CafeMenuItem;
use Ibiz\Modules\Cafe\Models\CafeOrder;
use Ibiz\Modules\Cafe\Models\CafeOrderLine;
use Ibiz\Modules\Cafe\Models\CafeTicket;
use Ibiz\Modules\Masters\Services\DocumentNumberService;
use Illuminate\Validation\ValidationException;

/**
 * Kitchen / bar display side: fires KOTs routed by station and advances their
 * status through the pending → in_progress → ready → served lifecycle.
 */
class CafeKdsService
{
    public function __construct(private readonly DocumentNumberService $numbering) {}

    /**
     * Route an order line to its station's ticket (creating the ticket on the
     * first line for that station). No-op when the line has no menu item or the
     * menu item is not routed to a station.
     */
    public function attachLine(CafeOrder $order, CafeOrderLine $line): ?CafeTicket
    {
        if ($line->menu_item_id === null) {
            return null;
        }

        $menuItem = CafeMenuItem::query()->find($line->menu_item_id);
        $stationId = $menuItem?->station_id;

        if ($stationId === null) {
            return null;
        }

        $ticket = CafeTicket::query()->firstOrCreate(
            [
                'order_id' => (int) $order->id,
                'station_id' => (int) $stationId,
                'status' => CafeTicket::STATUS_PENDING,
            ],
            [
                'ticket_no' => $this->numbering->allocate([
                    'numbering_type_key' => 'cafe.ticket',
                    'document_type' => 'cafe_ticket',
                ]),
                'fired_at' => now(),
            ],
        );

        $ticket->items()->create([
            'order_line_id' => (int) $line->id,
            'name' => $line->description !== null && $line->description !== ''
                ? $line->description
                : (string) ($menuItem?->name ?? 'Item'),
            'quantity' => (string) $line->quantity,
        ]);

        return $ticket;
    }

    /**
     * Advance a ticket's status, stamping the transition time once.
     */
    public function advance(CafeTicket $ticket, string $status): CafeTicket
    {
        if (! in_array($status, CafeTicket::STATUSES, true)) {
            throw ValidationException::withMessages([
                'status' => ['Invalid ticket status.'],
            ]);
        }

        $ticket->status = $status;

        match ($status) {
            CafeTicket::STATUS_IN_PROGRESS => $ticket->started_at ??= now(),
            CafeTicket::STATUS_READY => $ticket->ready_at ??= now(),
            CafeTicket::STATUS_SERVED => $ticket->served_at ??= now(),
            default => null,
        };

        $ticket->save();

        return $ticket->refresh()->load(['items', 'station']);
    }
}
