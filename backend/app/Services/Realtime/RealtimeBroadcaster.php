<?php

namespace App\Services\Realtime;

use App\Events\EntityBroadcastEvent;

/**
 * Low-level broadcaster that pushes a payload to a private channel.
 *
 * This is the seam between the realtime domain layer (BroadcastsTenantChanges,
 * RealtimeEventFactory) and Laravel's broadcast system. Today it dispatches
 * EntityBroadcastEvent synchronously; the outbox table (realtime_outbox) can be
 * plugged in here later for guaranteed delivery without touching callers.
 */
class RealtimeBroadcaster
{
    /**
     * @param  string  $channelName  Private channel name (no private- prefix).
     * @param  string  $eventName  Event name subscribers listen for.
     * @param  array<string, mixed>  $payload
     */
    public function broadcast(string $channelName, string $eventName, array $payload): void
    {
        EntityBroadcastEvent::dispatch($channelName, $eventName, $payload);
    }
}
