<?php

declare(strict_types=1);

namespace App\Traits;

use App\Services\Realtime\RealtimeEventFactory;
use Illuminate\Support\Facades\Cache;

/**
 * Fires a domain event after a tenant entity is written and invalidates any
 * cache keys that depend on that entity.
 *
 * Controllers use it as a single, consistent entrypoint so every mutation
 * (a) drops stale caches and (b) surfaces to the realtime layer (via
 * BroadcastsTenantChanges when composed) without each controller having to
 * know those mechanics.
 */
trait DispatchesTenantEntityEvents
{
    /**
     * @param  string  $entityType  Entity slug, e.g. "tax-settings".
     * @param  int|string  $entityId  Primary key of the mutated entity.
     * @param  string  $action  One of "created", "updated", "deleted".
     * @param  string  $moduleKey  Module owning the entity, e.g. "core".
     * @param  int|null  $companyId  Company scope of the entity, when applicable.
     * @param  array<string, mixed>  $payload  Extra change data for consumers.
     * @param  array<int, string>  $invalidates  Cache keys to forget.
     */
    public function entityEvent(
        string $entityType,
        int|string $entityId,
        string $action,
        string $moduleKey,
        ?int $companyId = null,
        array $payload = [],
        array $invalidates = [],
    ): void {
        foreach ($invalidates as $key) {
            Cache::forget($key);
        }

        // Realtime layer is optional for now; the broadcast trait only takes
        // effect once the Node companion services exist.
        if (
            class_exists(RealtimeEventFactory::class)
            && method_exists($this, 'broadcastEntityChanged')
        ) {
            $this->broadcastEntityChanged(
                eventType: "{$moduleKey}.{$entityType}.{$action}",
                moduleKey: $moduleKey,
                entityType: $entityType,
                entityId: $entityId,
                action: $action,
                payload: $payload,
                meta: $companyId !== null ? ['company_id' => $companyId] : [],
            );
        }
    }
}
