<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Support;

use Ibiz\Modules\Accounting\Models\CompanyAccount;

/**
 * Resolves a company-account bridge id for the sales posting pipeline from
 * either a company_accounts id or a tenant accounts id, falling back to
 * alias/code hints and finally a LIKE pattern. Mirrors the purchase module's
 * resolver so the resolution order cannot drift between modules.
 *
 * Returns null when nothing matches — callers decide whether that is a blocker
 * (revenue/customer) or merely a warning (COGS/inventory optional pair).
 */
final class SalesAccountResolver
{
    /**
     * @param  array<int, string>  $hints
     */
    public function resolve(mixed $value, array $hints = [], ?string $like = null): ?int
    {
        if ($value !== null && $value !== '') {
            $id = (int) $value;

            if (CompanyAccount::query()->whereKey($id)->exists()) {
                return $id;
            }

            $bridge = CompanyAccount::query()->where('account_id', $id)->first();

            if ($bridge !== null) {
                return (int) $bridge->id;
            }
        }

        foreach ($hints as $hint) {
            $bridge = CompanyAccount::query()
                ->where(function ($query) use ($hint): void {
                    $query->where('alias', $hint)->orWhere('code', $hint);
                })
                ->first();

            if ($bridge !== null) {
                return (int) $bridge->id;
            }
        }

        if ($like !== null) {
            $bridge = CompanyAccount::query()
                ->where(function ($query) use ($like): void {
                    $query->where('alias', 'like', $like)->orWhere('code', 'like', $like);
                })
                ->first();

            if ($bridge !== null) {
                return (int) $bridge->id;
            }
        }

        return null;
    }
}
