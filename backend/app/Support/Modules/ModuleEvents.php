<?php

declare(strict_types=1);

namespace App\Support\Modules;

/**
 * Helper for dispatching cross-module domain events (Plan 8.3).
 *
 * Domain events are only meaningful inside an active company context (a live
 * request with a resolved company). Dispatching during migrations, seeding,
 * or console work would broadcast noise with no company scope — this guard
 * centralizes that check so model hooks stay one line each.
 */
final class ModuleEvents
{
    /**
     * The active company id from the tenancy context, or null outside a
     * company-scoped request.
     */
    public static function activeCompanyId(): ?string
    {
        $id = config('tenant.company_id');

        return $id !== null && $id !== '' ? (string) $id : null;
    }

    /**
     * Dispatch a domain event only when a company context is active.
     */
    public static function dispatch(object $event): void
    {
        if (self::activeCompanyId() === null) {
            return;
        }

        event($event);
    }
}
