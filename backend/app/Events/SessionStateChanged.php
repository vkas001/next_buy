<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Notifies a signed-in client that its session is no longer current.
 *
 * Broadcast on `session.{realm}.{userId}` (realm = "central" or a tenant id).
 * The single-active-session rule is enforced server-side by
 * EnsureSessionCurrent; this event just makes the client notice the change
 * immediately instead of waiting for the next /auth/me poll.
 */
class SessionStateChanged implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * @param  string  $realm  "central" or the tenant id the session belongs to.
     * @param  int  $userId  The authenticated user's id in that realm.
     * @param  string  $event  "superseded" | "revoked" | "expired".
     * @param  string  $message  Human-readable reason for the client.
     */
    public function __construct(
        public string $realm,
        public int $userId,
        public string $event,
        public string $message,
    ) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("session.{$this->realm}.{$this->userId}"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'session.state.changed';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'realm' => $this->realm,
            'user_id' => $this->userId,
            'event' => $this->event,
            'message' => $this->message,
            'timestamp' => now()->toISOString(),
        ];
    }
}
