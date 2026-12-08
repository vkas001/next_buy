<?php

namespace App\Traits;

use App\Services\Realtime\RealtimeBroadcaster;
use App\Services\Realtime\RealtimeEventFactory;
use Illuminate\Database\Eloquent\Model;

trait BroadcastsTenantChanges
{
    protected ?RealtimeEventFactory $_eventFactory = null;

    protected ?RealtimeBroadcaster $_broadcaster = null;

    public function broadcastEntityChanged(
        string $eventType,
        string $moduleKey,
        string $entityType,
        int|string $entityId,
        string $action,
        array $payload,
        ?int $actorUserId = null,
        array $meta = [],
    ): void {
        $factory = $this->resolveEventFactory();

        $factory->broadcast(
            eventType: $eventType,
            moduleKey: $moduleKey,
            entityType: $entityType,
            entityId: $entityId,
            action: $action,
            payload: $payload,
            actorUserId: $actorUserId,
            meta: $meta,
        );
    }

    public function broadcastEntityCreated(
        string $moduleKey,
        string $entityType,
        Model $entity,
        array $extraPayload = [],
        ?int $actorUserId = null,
        array $meta = [],
    ): void {
        $this->broadcastEntityChanged(
            eventType: "{$moduleKey}.{$entityType}.created",
            moduleKey: $moduleKey,
            entityType: $entityType,
            entityId: $entity->getKey(),
            action: 'created',
            payload: $this->buildPayload($entity, $extraPayload),
            actorUserId: $actorUserId ?? $this->resolveUserId(),
            meta: $meta,
        );
    }

    public function broadcastEntityUpdated(
        string $moduleKey,
        string $entityType,
        Model $entity,
        array $extraPayload = [],
        ?int $actorUserId = null,
        array $meta = [],
    ): void {
        $this->broadcastEntityChanged(
            eventType: "{$moduleKey}.{$entityType}.updated",
            moduleKey: $moduleKey,
            entityType: $entityType,
            entityId: $entity->getKey(),
            action: 'updated',
            payload: $this->buildPayload($entity, $extraPayload),
            actorUserId: $actorUserId ?? $this->resolveUserId(),
            meta: $meta,
        );
    }

    public function broadcastEntityDeleted(
        string $moduleKey,
        string $entityType,
        Model $entity,
        array $extraPayload = [],
        ?int $actorUserId = null,
        array $meta = [],
    ): void {
        $this->broadcastEntityChanged(
            eventType: "{$moduleKey}.{$entityType}.deleted",
            moduleKey: $moduleKey,
            entityType: $entityType,
            entityId: $entity->getKey(),
            action: 'deleted',
            payload: $this->buildPayload($entity, $extraPayload),
            actorUserId: $actorUserId ?? $this->resolveUserId(),
            meta: $meta,
        );
    }

    public function broadcastNotification(
        string $tenantId,
        int $userId,
        string $type,
        string $title,
        ?string $body = null,
        ?string $actionUrl = null,
        ?string $icon = null,
    ): void {
        $factory = $this->resolveEventFactory();

        $factory->broadcastNotification(
            tenantId: $tenantId,
            userId: $userId,
            type: $type,
            title: $title,
            body: $body,
            actionUrl: $actionUrl,
            icon: $icon,
        );
    }

    protected function buildPayload(Model $entity, array $extra = []): array
    {
        $payload = [
            'id' => $entity->getKey(),
        ];

        $keys = ['voucher_no', 'voucher_number', 'number', 'status', 'total_amount',
            'total', 'amount', 'company_id', 'branch_id', 'fiscal_year_id'];

        foreach ($keys as $key) {
            if (isset($entity->{$key})) {
                $payload[$key] = $entity->{$key};
            }
        }

        return array_merge($payload, $extra);
    }

    protected function resolveEventFactory(): RealtimeEventFactory
    {
        if (! $this->_eventFactory) {
            $this->_broadcaster = app(RealtimeBroadcaster::class);
            $this->_eventFactory = app(RealtimeEventFactory::class);
        }

        return $this->_eventFactory;
    }

    protected function resolveUserId(): ?int
    {
        return auth()->guard('api')->id();
    }
}
