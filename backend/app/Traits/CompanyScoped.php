<?php

declare(strict_types=1);

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Config;

/**
 * Resolves the Eloquent connection for models whose data lives in a per-company
 * database (ibiz_<tenant_id>_c<company_id>). When a company context is active
 * (config('tenant.company_id') is set) and tenancy is initialized, the model
 * queries the 'company' connection. Otherwise it falls back to the tenant
 * connection (the default when tenancy is initialized).
 *
 * Company-scoped data is isolated by database, not by a WHERE filter, so no
 * `tenant_filter` global scope is applied. The trait still registers a no-op
 * scope under that name (and provides the TenantScoped helper stubs) so
 * existing call sites that remove/bypass the old column-based scope keep
 * working unchanged.
 */
trait CompanyScoped
{
    /**
     * Determine the connection name for the model.
     *
     * @return string|null
     */
    public function getConnectionName()
    {
        // An explicit connection override (e.g. ::on('company')) always wins —
        // the tiered guard resolves employee tokens with ::on('company')
        // before config('tenant.company_id') is set.
        if (isset($this->connection) && $this->connection !== null) {
            return $this->connection;
        }

        $companyId = Config::get('tenant.company_id');

        if ($companyId !== null && tenancy()->initialized) {
            return 'company';
        }

        if (method_exists(parent::class, 'getConnectionName')) {
            return parent::getConnectionName();
        }

        return null;
    }

    /**
     * Compatibility stub — company scoping is connection-based, so there is
     * nothing to disable. Accepts and ignores the callback's return.
     */
    public static function withoutTenantScopeForce(callable $callback): mixed
    {
        return $callback();
    }

    /**
     * Register a no-op `tenant_filter` scope so calls to
     * `withoutGlobalScope('tenant_filter')` (from the legacy TenantScoped era)
     * resolve instead of throwing "scope not found".
     */
    protected static function bootCompanyScoped(): void
    {
        static::addGlobalScope('tenant_filter', fn (Builder $builder) => $builder);
    }
}
