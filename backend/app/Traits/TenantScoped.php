<?php

namespace App\Traits;

use Illuminate\Support\Facades\Schema;

trait TenantScoped
{
    private static array $tenantScopeColumns = [];

    private static bool $tenantScopeForceDisabled = false;

    /**
     * Clear cached column information. Used between tests with different schemas.
     */
    public static function clearColumnCache(): void
    {
        static::$tenantScopeColumns = [];
    }

    /**
     * Temporarily disable forced company_id scoping for manual assignment.
     */
    public static function withoutTenantScopeForce(callable $callback): mixed
    {
        $previous = static::$tenantScopeForceDisabled;
        $previousScope = config('tenant.scope_disabled');
        static::$tenantScopeForceDisabled = true;
        config(['tenant.scope_disabled' => true]);
        try {
            return $callback();
        } finally {
            static::$tenantScopeForceDisabled = $previous;
            config(['tenant.scope_disabled' => $previousScope]);
        }
    }

    protected static function bootTenantScoped(): void
    {
        static::addGlobalScope('tenant_filter', function ($builder) {
            if (static::isTenantScopeDisabled()) {
                return;
            }

            $companyId = static::resolveCompanyId();
            $branchId = static::resolveBranchId();
            $table = $builder->getModel()->getTable();

            if ($companyId && static::tableHasColumn($table, 'company_id')) {
                $builder->where(function ($q) use ($table, $companyId) {
                    $q->where($table.'.company_id', $companyId);
                    if (static::tableHasColumn($table, 'is_global')) {
                        $q->orWhere($table.'.is_global', true);
                    }
                });
            }

            if ($branchId && static::tableHasColumn($table, 'branch_id') && static::scopeByBranch()) {
                $builder->where(function ($q) use ($table, $branchId) {
                    $q->where($table.'.branch_id', $branchId)
                        ->orWhereNull($table.'.branch_id');
                    if (static::tableHasColumn($table, 'is_global')) {
                        $q->orWhere($table.'.is_global', true);
                    }
                });
            }
        });

        static::creating(function ($model) {
            if (static::isTenantScopeDisabled()) {
                return;
            }

            $companyId = static::resolveCompanyId();
            $branchId = static::resolveBranchId();
            $hasCompanyCol = static::tableHasColumn($model->getTable(), 'company_id');
            $hasBranchCol = static::tableHasColumn($model->getTable(), 'branch_id');
            $isHttp = ! app()->runningInConsole();

            if ($hasCompanyCol) {
                if (! $companyId) {
                    if (! $model->company_id) {
                        if (! static::$tenantScopeForceDisabled) {
                            throw new \RuntimeException(
                                'Cannot create '.get_class($model).' without company_id. '
                                .'The TenantScoped trait requires a tenant context (config or request attribute), '
                                .'but neither was available. Ensure the route applies resolve.tenant.scope middleware '
                                .'or set config(\'tenant.company_id\') before creating outside HTTP context.'
                            );
                        }
                    }
                } elseif ($isHttp && ! static::$tenantScopeForceDisabled) {
                    $model->company_id = $companyId;
                } elseif (! $isHttp && ! $model->company_id) {
                    $model->company_id = $companyId;
                }
            }

            if ($hasBranchCol && $branchId) {
                $branchExplicitlyNull = array_key_exists('branch_id', $model->getAttributes())
                    && $model->getAttribute('branch_id') === null
                    && method_exists($model, 'preservesExplicitNullBranchId')
                    && $model->preservesExplicitNullBranchId();

                if (! $branchExplicitlyNull && ! $model->branch_id) {
                    $model->branch_id = $branchId;
                }
            }
        });
    }

    protected static function resolveCompanyId(): ?int
    {
        $req = request();

        return (int) (config('tenant.company_id')
            ?? ($req?->attributes->get('tenant_company_id'))) ?: null;
    }

    protected static function resolveBranchId(): ?int
    {
        $req = request();

        return (int) (config('tenant.branch_id')
            ?? ($req?->attributes->get('tenant_branch_id'))) ?: null;
    }

    protected static function isTenantScopeDisabled(): bool
    {
        return (bool) config('tenant.scope_disabled', false);
    }

    protected static function scopeByBranch(): bool
    {
        return true;
    }

    protected static function tableHasColumn(string $table, string $column): bool
    {
        if (! isset(static::$tenantScopeColumns[$table])) {
            static::$tenantScopeColumns[$table] = [];
        }

        if (! array_key_exists($column, static::$tenantScopeColumns[$table])) {
            static::$tenantScopeColumns[$table][$column] = Schema::hasColumn($table, $column);
        }

        return static::$tenantScopeColumns[$table][$column];
    }
}
