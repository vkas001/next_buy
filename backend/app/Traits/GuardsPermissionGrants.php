<?php

namespace App\Traits;

use App\Services\Audit\AuditLogger;
use Spatie\Permission\Models\Permission;

/**
 * RBAC granting guard shared by central user/role management.
 *
 * Enforces the "cannot grant what you don't hold" rule (RBAC design §5):
 * the actor must hold `permissions:manage` AND every permission being granted.
 */
trait GuardsPermissionGrants
{
    /**
     * Assert the authenticated actor is allowed to grant the given permissions.
     *
     * @param  array<int, string>  $permissionNames
     */
    protected function assertCanGrantPermissions(array $permissionNames): void
    {
        $actor = auth('api')->user();

        if (! $actor) {
            abort(403, 'Authentication required.');
        }

        if (! $actor->hasPermissionTo('permissions:manage')) {
            abort(403, 'You need the permissions:manage permission to grant access.');
        }

        $missing = [];
        foreach ($permissionNames as $name) {
            if (! Permission::where('name', $name)->exists()) {
                $missing[] = "{$name} (does not exist)";

                continue;
            }

            if (! $actor->hasPermissionTo($name)) {
                $missing[] = $name;
            }
        }

        if ($missing) {
            abort(403, 'You cannot grant permissions you do not hold: '.implode(', ', array_unique($missing)));
        }
    }

    /**
     * Audit a grant/revoke change on the central domain.
     *
     * @param  array<string, mixed>  $meta
     */
    protected function auditGrant(string $action, string $subjectType, int|string $subjectId, array $meta = []): void
    {
        AuditLogger::logEvent('central', $action, $subjectType, $subjectId, [], $meta);
    }
}
