<?php

declare(strict_types=1);

namespace Ibiz\Modules\Kds\Services;

use Ibiz\Modules\Kds\Models\KdsStation;
use Ibiz\Modules\Kds\Models\KdsTicket;
use Ibiz\Modules\Kds\Models\KdsTicketItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * KDS board engine: firing a ticket and its lines, and the forward-only status
 * ladder (pending → in_progress → ready → served) with the display timers.
 *
 * No money or stock is touched — KDS is operational only; the billable amount
 * stays on the originating sale/order. Every write runs inside a company
 * transaction so a ticket is never left inconsistent with its lines.
 */
class KdsService
{
    /**
     * Fire a ticket (and its lines) to a station.
     *
     * @param  array<string, mixed>  $data
     */
    public function fire(array $data): KdsTicket
    {
        return DB::connection('company')->transaction(function () use ($data): KdsTicket {
            $station = isset($data['station_id']) && $data['station_id'] !== null
                ? KdsStation::query()->findOrFail((int) $data['station_id'])
                : null;

            if ($station && ! $station->is_active) {
                throw ValidationException::withMessages([
                    'station_id' => ['The selected station is inactive.'],
                ]);
            }

            $now = now();

            $ticket = KdsTicket::query()->create([
                'station_id' => $station?->id,
                'ticket_no' => $this->nextTicketNo($now),
                'source_type' => $data['source_type'] ?? null,
                'source_id' => $data['source_id'] ?? null,
                'status' => KdsTicket::STATUS_PENDING,
                'notes' => $data['notes'] ?? null,
                'fired_at' => $now,
            ]);

            foreach ($data['items'] as $line) {
                $ticket->items()->create([
                    'name' => $line['name'],
                    'quantity' => $line['quantity'] ?? 1,
                    'note' => $line['note'] ?? null,
                    'status' => KdsTicketItem::STATUS_PENDING,
                    'fired_at' => $now,
                ]);
            }

            return $ticket->load(['station', 'items']);
        });
    }

    /**
     * Advance a ticket (and all of its lines) to the given status. Backwards
     * moves are rejected.
     */
    public function transition(KdsTicket $ticket, string $status): KdsTicket
    {
        $this->assertValidStatus($status, KdsTicket::STATUSES);

        if (KdsTicket::rank($status) < KdsTicket::rank($ticket->status)) {
            throw ValidationException::withMessages([
                'status' => ["A ticket cannot move backwards from [{$ticket->status}] to [{$status}]."],
            ]);
        }

        return DB::connection('company')->transaction(function () use ($ticket, $status): KdsTicket {
            $now = now();

            $ticket->status = $status;
            $this->stampTicketTimers($ticket, $now);
            $ticket->save();

            foreach ($ticket->items()->get() as $item) {
                $item->status = $status;
                $this->stampItemTimers($item, $now);
                $item->save();
            }

            return $ticket->refresh()->load(['station', 'items']);
        });
    }

    /**
     * Bump a single line, then roll the ticket up to the slowest line so a
     * ticket only reaches `ready` once every line has.
     */
    public function updateItemStatus(KdsTicket $ticket, int $itemId, string $status): KdsTicket
    {
        $this->assertValidStatus($status, KdsTicketItem::STATUSES);

        $item = $ticket->items()->findOrFail($itemId);

        if (KdsTicket::rank($status) < KdsTicket::rank($item->status)) {
            throw ValidationException::withMessages([
                'status' => ["An item cannot move backwards from [{$item->status}] to [{$status}]."],
            ]);
        }

        return DB::connection('company')->transaction(function () use ($ticket, $item, $status): KdsTicket {
            $now = now();

            $item->status = $status;
            $this->stampItemTimers($item, $now);
            $item->save();

            $items = $ticket->items()->get();

            if ($items->isNotEmpty()) {
                $slowest = $items->min(
                    fn (KdsTicketItem $line): int => KdsTicket::rank($line->status)
                );
                $rolled = KdsTicket::STATUSES[(int) $slowest];

                if (KdsTicket::rank($rolled) > KdsTicket::rank($ticket->status)) {
                    $ticket->status = $rolled;
                }
            }

            $this->stampTicketTimers($ticket, $now);
            $ticket->save();

            return $ticket->refresh()->load(['station', 'items']);
        });
    }

    private function stampTicketTimers(KdsTicket $ticket, Carbon $now): void
    {
        if ($ticket->fired_at === null) {
            $ticket->fired_at = $now;
        }

        if (in_array($ticket->status, [KdsTicket::STATUS_READY, KdsTicket::STATUS_SERVED], true) && $ticket->ready_at === null) {
            $ticket->ready_at = $now;
        }

        if ($ticket->status === KdsTicket::STATUS_SERVED && $ticket->served_at === null) {
            $ticket->served_at = $now;
        }
    }

    private function stampItemTimers(KdsTicketItem $item, Carbon $now): void
    {
        if ($item->fired_at === null) {
            $item->fired_at = $now;
        }

        if (in_array($item->status, [KdsTicketItem::STATUS_READY, KdsTicketItem::STATUS_SERVED], true) && $item->ready_at === null) {
            $item->ready_at = $now;
        }
    }

    /**
     * @param  array<int, string>  $allowed
     */
    private function assertValidStatus(string $status, array $allowed): void
    {
        if (! in_array($status, $allowed, true)) {
            throw ValidationException::withMessages([
                'status' => ["The status [{$status}] is not valid."],
            ]);
        }
    }

    /**
     * Sequential per-day ticket number: `K{YYMMDD}{NNNNN}`, retried until
     * unique. Called inside the fire transaction.
     */
    private function nextTicketNo(Carbon $at): string
    {
        $prefix = 'K'.$at->format('ymd');

        $sequence = KdsTicket::query()
            ->where('ticket_no', 'like', $prefix.'%')
            ->count();

        do {
            $sequence++;
            $candidate = $prefix.str_pad((string) $sequence, 5, '0', STR_PAD_LEFT);
        } while (KdsTicket::query()->where('ticket_no', $candidate)->exists());

        return $candidate;
    }
}
