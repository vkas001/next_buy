<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hrm\Enums;

/**
 * Employee lifecycle state (plan §3.3).
 *
 * `draft -> active`; `active <-> on_leave`; `active <-> suspended`; any
 * non-terminated state -> `terminated` (terminal). `on_leave`/`suspended`
 * are reversible states, not steps in a fixed chain.
 */
enum EmploymentStatus: string
{
    case Draft = 'draft';
    case Active = 'active';
    case OnLeave = 'on_leave';
    case Suspended = 'suspended';
    case Terminated = 'terminated';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::cases());
    }

    /**
     * States an employee may be moved to from `active`.
     *
     * @return list<self>
     */
    public function reversibleTargets(): array
    {
        return match ($this) {
            self::Draft => [self::Active],
            self::Active => [self::OnLeave, self::Suspended, self::Terminated],
            self::OnLeave, self::Suspended => [self::Active, self::Terminated],
            self::Terminated => [],
        };
    }
}
