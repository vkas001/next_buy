<?php

declare(strict_types=1);

namespace App\Services\Tenancy;

use Illuminate\Support\Facades\DB;

/**
 * Resolves and tracks the active company context on top of an
 * already-initialized tenant context.
 */
class CompanyContextResolver
{
    public function __construct(protected CompanyDatabaseManager $companyDatabaseManager) {}

    /**
     * Activate the company context by registering the company id and pointing
     * the "company" connection at the company database.
     *
     * Only the `company` connection is registered — the DEFAULT connection is
     * left pointing at the tenant database (stancl switches it per request) so
     * tenant-tier models keep working. Company-tier models/validation target
     * the company DB via CompanyScoped / model-class rules, which prefix the
     * `company.` connection automatically.
     *
     * The connection is registered BEFORE the company id lands in config so a
     * failure never leaves `tenant.company_id` pointing at an unregistered
     * connection.
     */
    public function resolve(int $companyId): void
    {
        $this->companyDatabaseManager->setCompanyConnection($companyId);

        config(['tenant.company_id' => $companyId]);
    }

    /**
     * Clear the active company context.
     */
    public function clear(): void
    {
        config(['tenant.company_id' => null]);

        config()->offsetUnset('database.connections.company');

        try {
            DB::purge('company');
        } catch (\Throwable) {
            // The company connection may not exist yet.
        }
    }

    /**
     * Determine whether a company context is currently active.
     */
    public function isCompanyContextActive(): bool
    {
        return tenancy()->initialized && config('tenant.company_id') !== null;
    }

    /**
     * Get the active company id, or null when no company context is active.
     */
    public function currentCompanyId(): ?int
    {
        return $this->isCompanyContextActive() ? (int) config('tenant.company_id') : null;
    }
}
