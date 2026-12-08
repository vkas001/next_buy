<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Services;

/**
 * Event → notification catalog: the single mapping from a domain type to its
 * category, priority, default channels and dedupe window. Adding a notification
 * is a row here (plus the domain trigger that fires it) — never a code branch.
 *
 * `dedupeWindowSeconds` collapses bursts (e.g. FailedLoginAttempt) and repeats
 * (LoginAlert) so security notifications cannot flood a recipient.
 */
final class NotificationTypeCatalog
{
    /**
     * @var array<string, array{category: string, priority: string, channels: array<int, string>, dedupeWindowSeconds: int|null}>
     */
    private const TYPES = [
        // Security
        'security.failed_login' => ['category' => 'security', 'priority' => 'high', 'channels' => ['mail'], 'dedupeWindowSeconds' => 900],
        'security.login_alert' => ['category' => 'security', 'priority' => 'high', 'channels' => ['mail'], 'dedupeWindowSeconds' => 86400],
        'security.password_changed' => ['category' => 'security', 'priority' => 'high', 'channels' => ['mail'], 'dedupeWindowSeconds' => null],
        'security.session_replaced' => ['category' => 'security', 'priority' => 'high', 'channels' => ['in_app'], 'dedupeWindowSeconds' => null],
        'access.changed' => ['category' => 'security', 'priority' => 'high', 'channels' => ['mail', 'in_app'], 'dedupeWindowSeconds' => null],

        // Admin
        'admin.fiscal_year_changed' => ['category' => 'admin', 'priority' => 'default', 'channels' => ['mail', 'in_app'], 'dedupeWindowSeconds' => null],

        // Operational
        'operational.low_stock' => ['category' => 'operational', 'priority' => 'default', 'channels' => ['in_app'], 'dedupeWindowSeconds' => 3600],
        'operational.pending_result' => ['category' => 'operational', 'priority' => 'default', 'channels' => ['in_app'], 'dedupeWindowSeconds' => null],
        'operational.ghost_session' => ['category' => 'operational', 'priority' => 'default', 'channels' => ['in_app'], 'dedupeWindowSeconds' => 3600],
        'operational.sync_conflict' => ['category' => 'operational', 'priority' => 'default', 'channels' => ['in_app'], 'dedupeWindowSeconds' => null],

        // Compliance
        'compliance.failed' => ['category' => 'compliance', 'priority' => 'high', 'channels' => ['mail', 'in_app'], 'dedupeWindowSeconds' => null],
        'invoice.status_changed' => ['category' => 'operational', 'priority' => 'default', 'channels' => ['in_app', 'mail'], 'dedupeWindowSeconds' => null],
    ];

    private const DEFAULT = [
        'category' => 'operational',
        'priority' => 'default',
        'channels' => ['in_app'],
        'dedupeWindowSeconds' => null,
    ];

    /**
     * @return array{category: string, priority: string, channels: array<int, string>, dedupeWindowSeconds: int|null}
     */
    public function for(string $type): array
    {
        return self::TYPES[$type] ?? self::DEFAULT;
    }

    public function knows(string $type): bool
    {
        return isset(self::TYPES[$type]);
    }

    /**
     * @return array<int, string>
     */
    public function allTypes(): array
    {
        return array_keys(self::TYPES);
    }
}
