<?php

declare(strict_types=1);

namespace Ibiz\Modules\Loyalty\Support;

/**
 * Loyalty tiers, derived from a customer's lifetime points. Thresholds are
 * evaluated highest-first so a large balance resolves to the top tier.
 */
final class LoyaltyTier
{
    public const BRONZE = 'bronze';

    public const SILVER = 'silver';

    public const GOLD = 'gold';

    public const PLATINUM = 'platinum';

    /** Minimum lifetime points required for each tier, highest first. */
    private const THRESHOLDS = [
        self::PLATINUM => 20000,
        self::GOLD => 5000,
        self::SILVER => 1000,
        self::BRONZE => 0,
    ];

    public static function forPoints(int $lifetimePoints): string
    {
        foreach (self::THRESHOLDS as $tier => $minimum) {
            if ($lifetimePoints >= $minimum) {
                return $tier;
            }
        }

        return self::BRONZE;
    }
}
