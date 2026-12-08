<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Enums;

/**
 * Shared publication lifecycle for every publishable website entity
 * (plan §2.5): draft -> scheduled -> published -> archived.
 *
 * Public visibility is always derived from `status` plus the
 * published_at/unpublished_at window — never from a controller-specific
 * condition. See the WebsitePublishable trait.
 */
enum ContentStatus: string
{
    case Draft = 'draft';
    case Scheduled = 'scheduled';
    case Published = 'published';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Scheduled => 'Scheduled',
            self::Published => 'Published',
            self::Archived => 'Archived',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::cases());
    }
}
