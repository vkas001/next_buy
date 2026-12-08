<?php

declare(strict_types=1);

namespace App\Services\Subscription;

use App\Models\Tenant;
use Illuminate\Http\JsonResponse;

/**
 * Server-side subscription limit enforcement (subscription-design §2.3).
 *
 * A limit is read from the tenant override first (`tenants.max_*`) and falls
 * back to the assigned package (`packages.max_*`). A negative value means
 * unlimited; null means unset (treated as unlimited).
 */
class LimitEnforcer
{
    /**
     * Resolved limit value, or null when unset.
     */
    public function value(Tenant $tenant, string $limit): ?int
    {
        $tenantValue = $tenant->getAttribute($limit);

        if ($tenantValue !== null) {
            return (int) $tenantValue;
        }

        $packageValue = $tenant->package?->getAttribute($limit);

        return $packageValue !== null ? (int) $packageValue : null;
    }

    /**
     * Whether adding one more item of `$limit` would exceed the plan.
     */
    public function reached(Tenant $tenant, string $limit, int $current): bool
    {
        $value = $this->value($tenant, $limit);

        if ($value === null || $value < 0) {
            return false;
        }

        return $current >= $value;
    }

    /**
     * A 403 upsell response when the limit is reached, otherwise null.
     */
    public function denial(Tenant $tenant, string $limit, int $current): ?JsonResponse
    {
        if (! $this->reached($tenant, $limit, $current)) {
            return null;
        }

        return response()->json([
            'error' => 'You have reached the limit for your current plan.',
            'limit' => $limit,
            'limit_value' => $this->value($tenant, $limit),
            'current_usage' => $current,
            'current_package' => $tenant->package?->display_name,
            'message' => 'Upgrade your subscription to continue.',
        ], 403);
    }
}
