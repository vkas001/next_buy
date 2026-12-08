<?php

declare(strict_types=1);

namespace App\Services\Central;

use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Derives central "subscriptions" from tenant package state.
 *
 * There is no separate subscriptions table — a tenant's subscription IS its
 * package assignment: `package_id`, `package_expires_at` and the `max_*`
 * limits. This service maps each tenant to the shape the central admin UI
 * expects, computing status and days-remaining.
 */
class SubscriptionInspector
{
    private const EXPIRING_SOON_DAYS = 7;

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public function list(?string $search = null, ?string $status = null): array
    {
        $rows = Tenant::query()
            ->with('package')
            ->get()
            ->map(fn (Tenant $tenant): array => $this->row($tenant));

        if ($status !== null && $status !== '') {
            $status = $status === 'expiring' ? 'expiring_soon' : $status;
            $rows = $rows->where('status', $status);
        }

        if ($search !== null && $search !== '') {
            $needle = mb_strtolower(trim($search));
            $rows = $rows->filter(fn (array $row): bool => str_contains(mb_strtolower((string) $row['tenant_name']), $needle)
                || str_contains(mb_strtolower((string) $row['tenant_id']), $needle)
                || str_contains(mb_strtolower((string) $row['package_name']), $needle));
        }

        $rows = $rows->values()->all();

        return ['items' => $rows, 'total' => count($rows)];
    }

    /**
     * @return array<string, mixed>
     */
    public function row(Tenant $tenant): array
    {
        $package = $tenant->package;
        $expiresAt = $tenant->package_expires_at;
        $daysRemaining = $expiresAt !== null
            ? max(0, (int) CarbonImmutable::now()->diffInDays(CarbonImmutable::parse($expiresAt), false))
            : null;

        return [
            'id' => $tenant->id,
            'tenant_id' => $tenant->id,
            'tenant_name' => $tenant->name,
            'package_id' => $tenant->package_id,
            'package_name' => $package?->display_name ?? 'No package',
            'package_price' => $package?->price ?? 0,
            'billing_cycle' => $package?->billing_cycle ?? 'monthly',
            'starts_at' => $tenant->created_at?->toISOString(),
            'expires_at' => $expiresAt?->toISOString(),
            'package_expires_at' => $expiresAt?->toISOString(),
            'days_remaining' => $daysRemaining ?? 0,
            'is_active' => (bool) $tenant->is_active,
            'status' => $this->status($tenant, $expiresAt, $daysRemaining),
            'max_users' => $tenant->max_users ?? $package?->max_users,
            'max_companies' => $tenant->max_companies,
            'max_storage_mb' => $tenant->max_storage_mb ?? $package?->max_storage_mb,
        ];
    }

    private function status(Tenant $tenant, ?CarbonInterface $expiresAt, ?int $daysRemaining): string
    {
        if (! $tenant->is_active) {
            return 'suspended';
        }

        if ($tenant->package_id === null) {
            return 'trial';
        }

        if ($expiresAt !== null && $expiresAt->isPast()) {
            return 'expired';
        }

        if ($daysRemaining !== null && $daysRemaining <= self::EXPIRING_SOON_DAYS) {
            return 'expiring_soon';
        }

        return 'active';
    }
}
