<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Generic realtime event used by the Realtime service layer.
 *
 * Unlike the domain events (TenantListUpdated, ...Provisioned), this class is
 * constructed at runtime with the channel, event name and payload resolved by
 * RealtimeEventFactory, so the tenant entity broadcast path (BroadcastsTenantChanges)
 * has a single, synchronously-delivered carrier.
 *
 * Implements ShouldBroadcastNow: provisioning progress and entity-change
 * notifications must reach the client while the triggering request is still
 * in flight — queueing them (ShouldBroadcast) would deliver them only after
 * the HTTP response returns, breaking the live-progress UX.
 */
class EntityBroadcastEvent implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * @param  string  $channelName  Private channel name (no private- prefix).
     * @param  string  $eventName  The broadcastAs event name (e.g. "core.tax-settings.updated").
     * @param  array<string, mixed>  $payload  Data delivered to subscribers.
     */
    public function __construct(
        public string $channelName,
        public string $eventName,
        public array $payload,
    ) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel($this->channelName),
        ];
    }

    public function broadcastAs(): string
    {
        return $this->eventName;
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return $this->payload;
    }
}
