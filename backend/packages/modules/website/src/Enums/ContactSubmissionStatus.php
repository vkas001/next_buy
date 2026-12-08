<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Enums;

/**
 * Management inbox lifecycle for public contact submissions (plan §3.5).
 *
 * Public responses never reveal which of these states a given email already
 * maps to; the status is management-only.
 */
enum ContactSubmissionStatus: string
{
    case New = 'new';
    case Read = 'read';
    case Replied = 'replied';
    case Archived = 'archived';
    case Spam = 'spam';

    public function label(): string
    {
        return match ($this) {
            self::New => 'New',
            self::Read => 'Read',
            self::Replied => 'Replied',
            self::Archived => 'Archived',
            self::Spam => 'Spam',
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
