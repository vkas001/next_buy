<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\AppModule;
use App\Models\InstalledAppModule;
use App\Models\Tenant;
use App\Models\TenantCompanyModule;
use App\Services\Modules\ModuleManifestParser;
use App\Services\Modules\ModuleRegistrar;
use App\Services\Tenancy\CompanyDatabaseManager;
use App\Support\Modules\ModuleAccess;
use App\Support\Modules\ModuleDatabase;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Symfony\Component\Yaml\Yaml;

class ModuleInstallCommand extends Command
{
    protected $signature = 'module:install
                            {key : Module key from app_modules.key}
                            {--tenant=* : Tenant IDs to install for (default: all tenants)}
                            {--companies=* : Company IDs to activate (default: all companies of target tenants)}
                            {--path= : Base path to the module package (auto-detected when omitted)}
                            {--force-features : Skip the required_features billing gate}';

    protected $description = 'Install a module: run migrations, register app_modules, seed permissions.';

    public function __construct(
        protected ModuleManifestParser $manifestParser,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $key = $this->argument('key');
        $basePath = $this->option('path');

        if (! $basePath) {
            $basePath = $this->resolveBasePath($key);
        }

        if (! $basePath || ! is_dir($basePath)) {
            $this->error("Module package not found for key '{$key}'. Tried packages/modules/{$key} and vendor/*/*/{$key}.");

            return self::FAILURE;
        }

        $this->line("Installing module [{$key}] from {$basePath}...");

        // 1. Parse manifest
        try {
            $manifest = $this->manifestParser->parse($basePath);
        } catch (\Throwable $e) {
            $this->error("Manifest parse failed: {$e->getMessage()}");

            return self::FAILURE;
        }

        $this->info("Parsed manifest for {$manifest['name']} v{$manifest['version']}.");

        // 2. Resolve target tenants
        $tenantIds = $this->option('tenant');
        if (empty($tenantIds)) {
            $tenantIds = Tenant::query()->where('is_active', true)->pluck('id')->all();
        }

        if (empty($tenantIds)) {
            $this->warn('No tenants to install for.');

            return self::SUCCESS;
        }

        // 3. Register/update app_modules row (needed for feature-gate metadata)
        $module = $this->registerAppModule($key, $manifest, $basePath);

        if (! $module) {
            return self::FAILURE;
        }

        // 4. Feature-gate at install time (decision 21): the tenant's package
        //    must include every required_features code, unless --force-features.
        //    Runs before migrations so unqualified tenants are never touched.
        $tenantIds = $this->filterTenantsByFeatures($tenantIds, $module);

        if (empty($tenantIds)) {
            $this->warn('No eligible tenants remain after the required_features gate — nothing installed.');

            return self::SUCCESS;
        }

        // 5. Run migrations per tier
        $this->runTierMigrations($key, $basePath, $manifest, $tenantIds);

        // 6. Seed installed_app_modules rows for target tenants
        $this->seedInstalledRows($module, $tenantIds, $manifest);

        // 7. Seed permissions
        $this->seedPermissions($basePath);

        // 8. Run ModuleSeeder per tenant/company
        $this->runModuleSeeder($basePath, $tenantIds, $manifest);

        $this->info("Module [{$key}] installed successfully.");

        return self::SUCCESS;
    }

    /**
     * Drop tenants whose package lacks the module's required features.
     *
     * @param  array<int, string>  $tenantIds
     * @return array<int, string>
     */
    protected function filterTenantsByFeatures(array $tenantIds, AppModule $module): array
    {
        $required = $module->required_features ?? [];

        if (empty($required) || $this->option('force-features')) {
            return $tenantIds;
        }

        $eligible = [];

        foreach ($tenantIds as $tenantId) {
            $tenant = Tenant::find($tenantId);

            if (! $tenant) {
                continue;
            }

            $missing = ModuleAccess::missingRequiredFeatures($tenant, $module);

            if (empty($missing)) {
                $eligible[] = $tenantId;
            } else {
                $this->warn("  Skipping tenant [{$tenantId}]: missing required features — ".implode(', ', $missing).'.');
            }
        }

        return $eligible;
    }

    protected function resolveBasePath(string $key): ?string
    {
        // Development path-repos: packages/modules/<key>
        $devPath = base_path("packages/modules/{$key}");

        if (is_dir($devPath)) {
            return $devPath;
        }

        // Production: scan vendor/<vendor>/<name> for payloads/module.yaml
        foreach (glob(base_path('vendor/*/*'), GLOB_ONLYDIR) as $vendorDir) {
            $candidate = "{$vendorDir}/payloads/module.yaml";

            if (is_file($candidate)) {
                $yaml = Yaml::parseFile($candidate);

                if (is_array($yaml) && ($yaml['key'] ?? null) === $key) {
                    return $vendorDir;
                }
            }
        }

        return null;
    }

    protected function runTierMigrations(string $key, string $basePath, array $manifest, array $tenantIds): void
    {
        $tiers = [];

        if (is_dir("{$basePath}/database/migrations/central")) {
            $tiers['central'] = "{$basePath}/database/migrations/central";
        }

        if (is_dir("{$basePath}/database/migrations/tenant")) {
            $tiers['tenant'] = "{$basePath}/database/migrations/tenant";
        }

        if (is_dir("{$basePath}/database/migrations/company")) {
            $tiers['company'] = "{$basePath}/database/migrations/company";
        }

        foreach ($tiers as $tier => $path) {
            if ($tier === 'central') {
                $this->runCentralMigrations($key, $path);
            } elseif ($tier === 'tenant') {
                $this->runTenantMigrations($key, $path, $tenantIds);
            } elseif ($tier === 'company') {
                $this->runCompanyMigrations($key, $path, $tenantIds);
            }
        }
    }

    protected function runCentralMigrations(string $key, string $path): void
    {
        $connection = config('tenancy.database.central_connection', 'central');

        if (! ModuleDatabase::needsMigrations($key, $connection)) {
            $this->line('  [central] Already installed — skipping migration.');

            return;
        }

        $this->line('  [central] Running migrations from '.$path.'...');

        Artisan::call('migrate', [
            '--path' => $path,
            '--realpath' => true,
            '--force' => true,
        ]);
    }

    protected function runTenantMigrations(string $key, string $path, array $tenantIds): void
    {
        foreach ($tenantIds as $tid) {
            tenancy()->initialize(Tenant::findOrFail($tid));

            try {
                if (! ModuleDatabase::needsMigrations($key, 'tenant')) {
                    $this->line("  [tenant] {$tid} — Already installed — skipping migration.");

                    continue;
                }

                $this->line("  [tenant] {$tid} — Running migrations from {$path}...");

                Artisan::call('migrate', [
                    '--path' => $path,
                    '--realpath' => true,
                    '--force' => true,
                ]);
            } finally {
                tenancy()->end();
            }
        }
    }

    protected function runCompanyMigrations(string $key, string $path, array $tenantIds): void
    {
        foreach ($tenantIds as $tid) {
            $tenant = Tenant::find($tid);

            if (! $tenant) {
                continue;
            }

            tenancy()->initialize($tenant);

            try {
                $companies = DB::connection('tenant')->table('companies')->where('is_active', true)->pluck('id');

                foreach ($companies as $companyId) {
                    app(CompanyDatabaseManager::class)->setCompanyConnection((int) $companyId, $tid);

                    if (! ModuleDatabase::needsMigrations($key, 'company')) {
                        $this->line("  [company] {$companyId} — Already installed — skipping migration.");

                        continue;
                    }

                    $this->line("  [company] Running migrations for company {$companyId}...");

                    Artisan::call('migrate', [
                        '--database' => 'company',
                        '--path' => $path,
                        '--realpath' => true,
                        '--force' => true,
                    ]);
                }
            } finally {
                tenancy()->end();
            }
        }
    }

    protected function registerAppModule(string $key, array $manifest, string $basePath): ?AppModule
    {
        try {
            // The registrar owns app_modules reconciliation: one headless
            // module row (feature gating) + any launcher windows declared
            // under `apps`, all tagged `managed_by = module:<key>`.
            $module = app(ModuleRegistrar::class)->register($key, $manifest);
            $this->info("Registered app_modules row for [{$key}] (id={$module->id}).");

            return $module;
        } catch (\Throwable $e) {
            $this->error("Failed to register app_modules row: {$e->getMessage()}");

            return null;
        }
    }

    protected function seedInstalledRows(AppModule $module, array $tenantIds, array $manifest): void
    {
        $count = 0;
        $companiesOption = $this->option('companies');

        foreach ($tenantIds as $tid) {
            InstalledAppModule::updateOrCreate(
                ['tenant_id' => $tid, 'app_module_id' => $module->id],
                ['status' => 'enabled', 'version' => $manifest['version'], 'installed_at' => now()]
            );
            $count++;

            // Per-company activation (decision 19): when --companies is given,
            // seed tenant_company_modules rows for those companies. Without it,
            // company activation happens later (per-company opt-in UI).
            if (! empty($companiesOption)) {
                foreach ($companiesOption as $companyId) {
                    TenantCompanyModule::updateOrCreate(
                        [
                            'tenant_id' => $tid,
                            'app_module_id' => $module->id,
                            'company_id' => (int) $companyId,
                        ],
                        ['status' => 'enabled']
                    );
                }
            }
        }

        $this->info("Seeded {$count} installed_app_modules rows.".($companiesOption ? ' + per-company activation rows.' : ''));
    }

    protected function seedPermissions(string $basePath): void
    {
        $permsFile = "{$basePath}/payloads/permissions.yaml";

        if (! is_file($permsFile)) {
            return;
        }

        $permissions = $this->manifestParser->parsePermissions($basePath);

        if (empty($permissions)) {
            return;
        }

        $count = 0;

        foreach ($permissions as $name) {
            Permission::insertOrIgnore(['name' => $name, 'guard_name' => 'api']);
            $count++;
        }

        $this->info("Seeded {$count} permissions.");
    }

    protected function runModuleSeeder(string $basePath, array $tenantIds, array $manifest): void
    {
        $seeder = "{$basePath}/database/seeders/ModuleSeeder.php";

        if (! is_file($seeder)) {
            return;
        }

        // Prefer an explicitly declared seeder class, else the conventional
        // <ModuleKey>\ModuleSeeder FQCN.
        $class = $manifest['seeder_class'] ?? null;

        if (! $class) {
            $class = implode('\\', array_map('ucfirst', explode('_', $manifest['key'] ?? 'module'))).'\\ModuleSeeder';
        }

        if (! class_exists($class)) {
            $this->warn("Seeder class [{$class}] not autoloadable — skipped.");

            return;
        }

        foreach ($tenantIds as $tid) {
            tenancy()->initialize(Tenant::findOrFail($tid));

            try {
                Artisan::call('db:seed', ['--class' => $class, '--force' => true]);
            } finally {
                tenancy()->end();
            }
        }
    }
}
