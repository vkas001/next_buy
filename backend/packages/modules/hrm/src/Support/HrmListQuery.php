<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hrm\Support;

use Illuminate\Http\Request;

/**
 * Shared, allowlisted list contract for HRM management endpoints (plan §6.1).
 *
 * Pagination is bounded, `sort_by`/`sort_dir` resolve against a server-side
 * allowlist (anything else falls back to the default), and `search` is
 * length-limited and LIKE-escaped so a crafted value cannot become a wildcard
 * scan.
 */
final class HrmListQuery
{
    public const MAX_PER_PAGE = 100;

    public const DEFAULT_PER_PAGE = 15;

    public const MAX_SEARCH_LENGTH = 100;

    public static function perPage(Request $request, int $default = self::DEFAULT_PER_PAGE, int $max = self::MAX_PER_PAGE): int
    {
        $perPage = (int) $request->input('per_page', $default);

        if ($perPage < 1) {
            $perPage = $default;
        }

        return max(1, min($max, $perPage));
    }

    /**
     * @param  list<string>  $allowed
     */
    public static function sortBy(Request $request, array $allowed, string $default): string
    {
        $requested = $request->input('sort_by');
        $requested = is_string($requested) ? trim($requested) : '';

        if (in_array($requested, $allowed, true)) {
            return $requested;
        }

        return in_array($default, $allowed, true) ? $default : ($allowed[0] ?? 'id');
    }

    /**
     * @param  list<string>  $allowed
     */
    public static function sortDirection(Request $request, string $default = 'desc', array $allowed = ['asc', 'desc']): string
    {
        $requested = $request->input('sort_dir');
        $requested = is_string($requested) ? strtolower(trim($requested)) : '';

        return in_array($requested, $allowed, true) ? $requested : $default;
    }

    public static function search(Request $request, int $maxLength = self::MAX_SEARCH_LENGTH): ?string
    {
        $search = $request->input('search');

        if (! is_string($search)) {
            return null;
        }

        $search = trim($search);

        if ($search === '') {
            return null;
        }

        return mb_substr($search, 0, $maxLength);
    }

    public static function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $value);
    }
}
