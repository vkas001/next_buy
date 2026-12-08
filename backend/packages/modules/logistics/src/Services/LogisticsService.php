<?php

declare(strict_types=1);

namespace Ibiz\Modules\Logistics\Services;

use Ibiz\Modules\Logistics\Models\LogShipment;
use Ibiz\Modules\Masters\Services\DocumentNumberService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Shipment lifecycle: gapless numbering, status transitions, and tracking
 * events. All writes run inside a transaction; the status machine is
 * idempotent (a repeated transition is a no-op) and rejects illegal moves.
 */
class LogisticsService
{
    public function __construct(private readonly DocumentNumberService $numbering) {}

    /**
     * Create a shipment, allocating its gapless `shipment_no`.
     *
     * @param  array<string, mixed>  $data
     */
    public function createShipment(array $data): LogShipment
    {
        return DB::transaction(function () use ($data): LogShipment {
            $data['shipment_no'] = $data['shipment_no'] ?? $this->numbering->allocate([
                'numbering_type_key' => 'logistics.shipment',
                'document_type' => 'shipment',
            ]);
            $data['status'] = $data['status'] ?? LogShipment::STATUS_DRAFT;

            return LogShipment::query()->create($data);
        });
    }

    /**
     * Move a shipment along the canonical lifecycle. Idempotent; illegal moves
     * are rejected. Dispatch/deliver stamp their respective timestamps.
     */
    public function transition(LogShipment $shipment, string $to): LogShipment
    {
        if (! in_array($to, LogShipment::STATUSES, true)) {
            throw ValidationException::withMessages(['status' => ["Unknown status [{$to}]."]]);
        }

        if (! $shipment->canTransitionTo($to)) {
            throw ValidationException::withMessages([
                'status' => ["Cannot move a shipment from [{$shipment->status}] to [{$to}]."],
            ]);
        }

        if ($shipment->status === $to) {
            return $shipment; // idempotent
        }

        $shipment->status = $to;

        match ($to) {
            LogShipment::STATUS_DISPATCHED => $shipment->dispatched_at = now(),
            LogShipment::STATUS_DELIVERED => $shipment->delivered_at = now(),
            default => null,
        };

        $shipment->save();

        return $shipment;
    }

    /**
     * Record a tracking event and advance the shipment to the event's status
     * when that is a legal forward move.
     *
     * @param  array<string, mixed>  $data
     */
    public function recordEvent(LogShipment $shipment, array $data): LogShipment
    {
        return DB::transaction(function () use ($shipment, $data): LogShipment {
            $data['occurred_at'] = $data['occurred_at'] ?? now();

            $shipment->events()->create($data);

            if (isset($data['status']) && $data['status'] !== $shipment->status) {
                $this->transition($shipment, (string) $data['status']);
            }

            return $shipment->refresh();
        });
    }
}
