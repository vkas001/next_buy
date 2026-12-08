<?php

namespace App\Services\Realtime;

/**
 * Builds realtime events from domain mutations and hands them to the
 * broadcaster.
 *
 * Used by the BroadcastsTenantChanges trait so controllers can surface entity
 * changes and notifications without knowing the channel/event mechanics.
 */
class RealtimeEventFactory
{
    public function __construct(protected RealtimeBroadcaster $broadcaster) {}

    /**
     * Broadcast an entity change to the channel that scopes the entity.
     *
     * @param  string  $eventType  e.g. "core.tax-settings.updated".
     * @param  string  $moduleKey  Module owning the entity, e.g. "core".
     * @param  string  $entityType  Entity slug, e.g. "tax-settings".
     * @param  string  $action  created|updated|deleted.
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $meta  May carry company_id to scope to a company channel.
     */
    public function broadcast(
        string $eventType,
        string $moduleKey,
        string $entityType,
        int|string $entityId,
        string $action,
        array $payload,
        ?int $actorUserId = null,
        array $meta = [],
    ): void {
        $this->broadcaster->broadcast(
            channelName: $this->resolveChannel($meta),
            eventName: $eventType,
            payload: [
                'module_key' => $moduleKey,
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'action' => $action,
                'payload' => $payload,
                'actor_user_id' => $actorUserId,
                'meta' => $meta,
                'timestamp' => now()->toISOString(),
            ],
        );
    }

    /**
     * Broadcast a notification to a single user.
     */
    public function broadcastNotification(
        string $tenantId,
        int $userId,
        string $type,
        string $title,
        ?string $body = null,
        ?string $actionUrl = null,
        ?string $icon = null,
    ): void {
        $this->broadcaster->broadcast(
            channelName: "user.{$userId}",
            eventName: "notification.{$type}",
            payload: [
                'tenant_id' => $tenantId,
                'user_id' => $userId,
                'type' => $type,
                'title' => $title,
                'body' => $body,
                'action_url' => $actionUrl,
                'icon' => $icon,
                'timestamp' => now()->toISOString(),
            ],
        );
    }

    /**
     * Resolve the channel the entity belongs to: company-scoped entities go to
     * company.{id}, otherwise fall back to the initialized tenant (or the
     * central channel when running in the platform scope).
     *
     * @param  array<string, mixed>  $meta
     */
    protected function resolveChannel(array $meta): string
    {
        if (isset($meta['company_id'])) {
            return 'company.'.$meta['company_id'];
        }

        if (tenancy()->initialized) {
            return 'tenant.'.tenant('id');
        }

        return 'central.tenants';
    }
}
