<?php

declare(strict_types=1);

namespace App\Support\Modules;

use App\Models\AppModule;
use App\Models\InstalledAppModule;
use App\Models\Tenant;
use App\Models\TenantCompanyModule;

/**
 * Module activation helpers.
 *
 * `missingRequiredFeatures()` / `hasRequiredFeatures()` are the subscription
 * feature-gate used by `module:install` and the `module.enabled` middleware.
 * `companyEnabled()` is the boolean "is this module enabled for a company"
 * used by host-bound public/device resolvers, which must answer with a boolean
 * (so they can return a neutral 404) rather than abort like the authenticated
 * `EnsureModuleEnabled` middleware.
 */
class ModuleAccess
{
    /**
     * Feature codes the tenant's package is missing for this module.
     *
     * A module's `required_features` (from module.yaml / app_modules) are
     * subscription feature codes that the tenant's package must include.
     * Enforced at install time (module:install) AND at request time
     * (module.enabled middleware).
     *
     * @return array<int, string>
     */
    public static function missingRequiredFeatures(Tenant $tenant, AppModule $module): array
    {
        $required = $module->required_features ?? [];

        if (empty($required)) {
            return [];
        }

        $missing = [];

        foreach ($required as $featureCode) {
            if (! $tenant->hasFeature($featureCode)) {
                $missing[] = $featureCode;
            }
        }

        return $missing;
    }

    /**
     * Whether the tenant's package includes every feature the module requires.
     */
    public static function hasRequiredFeatures(Tenant $tenant, AppModule $module): bool
    {
        return empty(self::missingRequiredFeatures($tenant, $module));
    }

    public static function companyEnabled(Tenant $tenant, int $companyId, string $moduleKey): bool
    {
        $module = AppModule::query()
            ->where('key', $moduleKey)
            ->where('is_active', true)
            ->first();

        if ($module === null) {
            return false;
        }

        $installed = InstalledAppModule::query()
            ->where('tenant_id', $tenant->id)
            ->where('app_module_id', $module->id)
            ->where('status', 'enabled')
            ->exists();

        if (! $installed) {
            return false;
        }

        $companyRow = TenantCompanyModule::query()
            ->where('tenant_id', $tenant->id)
            ->where('app_module_id', $module->id)
            ->where('company_id', $companyId)
            ->first();

        return $companyRow === null || $companyRow->status === 'enabled';
    }

    /**
     * Whether a company's industry category may use a module.
     *
     * A module with no `module_categories` rows is universal (always allowed).
     * A restricted module is allowed only when the company category is one of
     * its `category_key`s. A null category imposes no restriction (the gate is
     * meant to constrain companies that have declared a category) �?" matching
     * the manifest, which skips its category filter for a null category.
     */
    public static function categoryAllowedFor(?string $companyCategory, AppModule $module): bool
    {
        $restricted = $module->restrictedCategoryKeys();

        if ($restricted === null) {
            return true;
        }

        if ($companyCategory === null || $companyCategory === '') {
            return true;
        }

        return in_array($companyCategory, $restricted, true);
    }
}
