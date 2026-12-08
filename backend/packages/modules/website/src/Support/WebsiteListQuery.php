<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Support;

use Illuminate\Http\Request;

/**
 * Shared, allowlisted list contract for the website public and management
 * endpoints (plan §5.1 / §5.2).
 *
 * Pagination is bounded, `sort_by`/`sort_dir` are resolved against a
 * server-side allowlist (anything else silently falls back to the default),
 * and `search` is length-limited and LIKE-escaped so a crafted value cannot
 * turn into a wildcard scan.
 */
final class WebsiteListQuery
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

        return min($max, $perPage);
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

    public static function boolean(Request $request, string $key): ?bool
    {
        if (! $request->has($key)) {
            return null;
        }

        $value = $request->input($key);

        if (is_bool($value)) {
            return $value;
        }

        if (is_string($value)) {
            return match (strtolower(trim($value))) {
                '1', 'true', 'yes', 'on' => true,
                '0', 'false', 'no', 'off', '' => false,
                default => null,
            };
        }

        if (is_numeric($value)) {
            return (bool) $value;
        }

        return null;
    }
}
