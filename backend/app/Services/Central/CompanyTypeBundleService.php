<?php

declare(strict_types=1);

namespace App\Services\Central;

use App\Models\Company;
use App\Models\CompanyType;
use App\Models\ModuleCategory;
use App\Models\Tenant;
use App\Services\Audit\AuditLogger;
use App\Services\Tenancy\TenantProvisioningService;

/**
 * Company-type → module bundle governance.
 *
 * The bundle itself lives in the central `module_categories` pivot (keyed by
 * the company-type key). `bump()` records that the bundle changed;
 * `apply()` re-applies the current bundle's default modules to every existing
 * company of that type (idempotent) and audits the change.
 */
class CompanyTypeBundleService
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function bundle(string $typeKey): array
    {
        return ModuleCategory::query()
            ->with('module')
            ->where('category_key', $typeKey)
            ->get()
            ->map(fn (ModuleCategory $row): array => [
                'app_module_id' => $row->app_module_id,
                'key' => $row->module?->key,
                'display_name' => $row->module?->display_name,
                'default_in_category' => (bool) $row->default_in_category,
            ])
            ->values()
            ->all();
    }

    public function bump(string $typeKey): int
    {
        $type = CompanyType::query()->where('key', $typeKey)->firstOrFail();
        $type->increment('bundle_version');

        return (int) $type->fresh()->bundle_version;
    }

    /**
     * Apply the current bundle defaults to every existing company of this type.
     *
     * @return array{type: string, tenants: int, installs: int, bundle_version: int|null}
     */
    public function apply(string $typeKey): array
    {
        $provisioning = app(TenantProvisioningService::class);
        $installs = 0;
        $tenantCount = 0;

        foreach (Tenant::query()->get() as $tenant) {
            tenancy()->initialize($tenant);

            try {
                $companyIds = Company::query()
                    ->where('category', $typeKey)
                    ->pluck('id');

                foreach ($companyIds as $companyId) {
                    $installs += $provisioning->installCategoryDefaultsForCompany(
                        (string) $tenant->id,
                        (int) $companyId,
                        $typeKey,
                    );
                }

                if ($companyIds->isNotEmpty()) {
                    $tenantCount++;
                }
            } finally {
                tenancy()->end();
            }
        }

        $type = CompanyType::query()->where('key', $typeKey)->first();

        AuditLogger::logEvent('central', 'company_type_bundle_applied', CompanyType::class, $type?->id, [], [
            'type' => $typeKey,
            'tenants' => $tenantCount,
            'installs' => $installs,
        ]);

        return [
            'type' => $typeKey,
            'tenants' => $tenantCount,
            'installs' => $installs,
            'bundle_version' => $type?->bundle_version,
        ];
    }
}
