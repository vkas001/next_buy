<?php

declare(strict_types=1);

namespace App\Services\Api;

use Illuminate\Http\Request;

/**
 * Resolves common request-driven query preferences shared across controllers.
 *
 * Keeps per-controller "should I?" logic out of the controllers so the same
 * rules (pagination override, relation eager-loading flags) stay consistent
 * and testable in one place.
 */
class QueryResolver
{
    /**
     * Whether the request wants the full result set instead of pagination.
     *
     * Accepted: paginate=false|all|0|no.
     */
    public function wantsAllData(Request $request): bool
    {
        $value = strtolower((string) $request->query('paginate', 'true'));

        return in_array($value, ['false', 'all', '0', 'no'], true);
    }

    /**
     * Whether the request wants a named relation set loaded via `?load_{key}=1`.
     *
     * e.g. load_rbac=1, load_features=1.
     */
    public function wants(string $key, Request $request): bool
    {
        return $request->boolean("load_{$key}");
    }

    /**
     * Whether the request wants the roles/permissions relations loaded.
     */
    public function wantsRbac(Request $request): bool
    {
        return $this->wants('rbac', $request);
    }

    /**
     * The trimmed search term from `?search=`, or null when absent/blank.
     */
    public function searchTerm(Request $request): ?string
    {
        if (! $request->filled('search')) {
            return null;
        }

        $term = trim($request->string('search')->toString());

        return $term === '' ? null : $term;
    }
}
