<?php

declare(strict_types=1);

namespace App\Services\Tenancy;

use App\Events\CompanyDatabaseProvisioned;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Manages the lifecycle of the per-company databases
 * (one database per company, named "ibiz_<tenant_id>_c<company_id>").
 */
class CompanyDatabaseManager
{
    public function __construct(
        protected ConfigRepository $config,
        protected TenantProvisioningService $tenantProvisioningService
    ) {}

    /**
     * Get the database name for the given company.
     *
     * @param  string|null  $tenantId  Explicit tenant id. Defaults to the
     *                                 active tenancy context when not provided.
     */
    public function databaseName(int $companyId, ?string $tenantId = null): string
    {
        $tenantId ??= tenancy()->tenant?->id;

        if ($tenantId === null) {
            throw new RuntimeException('Cannot build a company database name without an initialized tenant context.');
        }

        return config('tenancy.database.prefix', 'ibiz_').$tenantId.'_c'.$companyId;
    }

    /**
     * Determine whether the company database already exists on the server.
     */
    public function exists(int $companyId, ?string $tenantId = null): bool
    {
        $databaseName = $this->databaseName($companyId, $tenantId);

        try {
            $results = DB::connection('tenant')->select(
                'SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?',
                [$databaseName]
            );

            return count($results) > 0;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Create the company database.
     */
    public function create(int $companyId, ?string $tenantId = null): bool
    {
        if ($this->exists($companyId, $tenantId)) {
            return false;
        }

        $databaseName = $this->databaseName($companyId, $tenantId);

        try {
            DB::connection('tenant')->statement(
                "CREATE DATABASE `{$databaseName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
            );

            return true;
        } catch (\Throwable $exception) {
            throw new RuntimeException(
                "Failed to create company database [{$databaseName}] for company [{$companyId}].",
                0,
                $exception
            );
        }
    }

    /**
     * Drop the company database.
     */
    public function drop(int $companyId, ?string $tenantId = null): void
    {
        $databaseName = $this->databaseName($companyId, $tenantId);

        try {
            DB::connection('tenant')->statement("DROP DATABASE IF EXISTS `{$databaseName}`");
        } catch (\Throwable $exception) {
            throw new RuntimeException(
                "Failed to drop company database [{$databaseName}] for company [{$companyId}].",
                0,
                $exception
            );
        }
    }

    /**
     * Point the "company" connection at the company database, cloning the
     * active tenant connection config (falling back to the central one).
     */
    public function setCompanyConnection(int $companyId, ?string $tenantId = null): void
    {
        $tenantConnection = config('database.connections.tenant');

        if (! is_array($tenantConnection)) {
            $tenantConnection = config('database.connections.'.config('tenancy.database.central_connection', 'central'));
        }

        // SQLite resolves database names as file paths (mirroring stancl's
        // SQLiteDatabaseManager); MySQL uses the bare schema name.
        $database = $this->databaseName($companyId, $tenantId);

        if (($tenantConnection['driver'] ?? null) === 'sqlite') {
            $database = database_path($database);
        }

        config([
            'database.connections.company' => array_merge($tenantConnection, [
                'database' => $database,
            ]),
        ]);

        DB::purge('company');
    }

    /**
     * Run the full migration set against the company database.
     *
     * The company database is self-contained: it mirrors the tenant-level
     * reference tables (companies, branches, currencies, users, roles) and
     * then builds all operational tables, so the foreign keys declared by
     * operational migrations resolve within the same database.
     */
    public function migrate(int $companyId, ?string $tenantId = null): void
    {
        $this->setCompanyConnection($companyId, $tenantId);

        $exitCode = Artisan::call('migrate', [
            '--database' => 'company',
            '--path' => $this->companyMigrationPaths(),
            '--force' => true,
            '--realpath' => true,
        ]);

        // The migrate command swallows per-migration failures and only
        // signals via exit code — surface them, otherwise provisioning
        // "succeeds" with a half-empty schema.
        if ($exitCode !== 0) {
            throw new RuntimeException(
                "Company migrations failed for [{$this->databaseName($companyId, $tenantId)}]: ".trim(Artisan::output()),
            );
        }
    }

    /**
     * All company-tier migration folders (00_foundation through 21_triggers)
     * run against the company database to make it self-contained. This is the
     * full list — independent of config('tenancy.migration_parameters'), which
     * only carries the tenant-tier folders (00 + 01_tenant) for the tenant DB.
     *
     * Tenant-level reference tables (accounts, account_groups, companies) are
     * NOT included here — they live in the tenant DB and are resolved via
     * Eloquent relationships (e.g. CompanyAccount.account_id is an
     * application-level reference, not a database FK).
     */
    public function companyMigrationPaths(): array
    {
        // 03_inventory + 04_stock live in packages/modules/inventory
        // (ibiz/inventory-module), 02_accounting + 05_voucher in
        // packages/modules/accounting (ibiz/accounting-module),
        // 06_sales in packages/modules/sales (ibiz/sales-module)
        // — appended via config('modules.company_migration_paths').
        $folders = [
            '00_foundation',
            '01_company',
            '07_tax',
            '08_bill_sundry',
            '12_promotion',
            '13_nepal',
            '14_terminal',
            '16_document',
            '17_cbms',
            '18_ird',
            '19_webhooks',
            '21_triggers',
        ];

        $paths = array_map(fn (string $folder) => database_path("migrations/tenant/{$folder}"), $folders);

        // Module packages append their company migration dirs at boot
        // (ModuleServiceProvider::registerMigrationPaths) — new company DBs
        // automatically get module tables with no per-module shell changes.
        $modulePaths = array_values((array) config('modules.company_migration_paths', []));

        // fiscal_years is company-tier reference data owned by the masters
        // module, but it is a FK target for kernel folders (13_nepal) and for
        // other modules' company migrations. Run the masters path immediately
        // after 01_company instead of at the end so those FKs resolve.
        $mastersMarker = DIRECTORY_SEPARATOR.'masters'.DIRECTORY_SEPARATOR;
        $mastersPath = null;

        foreach ($modulePaths as $modulePath) {
            if (str_contains($modulePath, $mastersMarker)) {
                $mastersPath = $modulePath;

                break;
            }
        }

        if ($mastersPath !== null) {
            $modulePaths = array_values(array_filter(
                $modulePaths,
                fn (string $path) => $path !== $mastersPath
            ));

            $anchor = array_search(database_path('migrations/tenant/01_company'), $paths, true);

            if ($anchor !== false) {
                array_splice($paths, $anchor + 1, 0, [$mastersPath]);
            }
        }

        return array_merge($paths, $modulePaths);
    }

    /**
     * Seed the company database.
     *
     * Temporarily makes `company` the default connection so that model-based
     * queries in the operational seeders (e.g. `Company::all()`) resolve
     * against the company database rather than the tenant database. The
     * previous default is restored afterwards.
     */
    public function seed(int $companyId, ?string $tenantId = null, ?string $companyName = null): void
    {
        $this->setCompanyConnection($companyId, $tenantId);

        $previousDefault = config('database.default');

        config([
            'tenant.company_id' => $companyId,
            'tenant.company_name' => $companyName ?? 'Company '.$companyId,
            'database.default' => 'company',
        ]);

        DB::purge('company');

        try {
            // Step 1: Seed the masters (core reference data) FIRST so every
            // dependent seeder finds its FK targets (currencies, tax
            // categories, company mirror, etc.).
            $mastersExitCode = Artisan::call('db:seed', [
                '--database' => 'company',
                '--class' => 'Ibiz\Modules\Masters\Database\Seeders\MastersDatabaseSeeder',
                '--force' => true,
            ]);

            if ($mastersExitCode !== 0) {
                throw new RuntimeException(
                    'Company masters seeding failed: '.trim(Artisan::output()),
                );
            }

            // Step 2: Seed the remaining company data.
            $exitCode = Artisan::call('db:seed', [
                '--database' => 'company',
                '--class' => 'Database\Seeders\CompanyDatabaseSeeder',
                '--force' => true,
            ]);

            if ($exitCode !== 0) {
                throw new RuntimeException(
                    'Company seeding failed: '.trim(Artisan::output()),
                );
            }
        } finally {
            config(['database.default' => $previousDefault]);
            DB::purge('company');
        }
    }

    /**
     * Provision the company database: create, migrate and seed it.
     *
     * If the database already exists it is only treated as provisioned when
     * the full migration set has been applied. A database left partially
     * provisioned by a failed run (migrations table exists but incomplete) is
     * dropped and rebuilt from a clean slate.
     */
    public function provision(int $companyId, ?string $tenantId = null, ?string $companyName = null): void
    {
        // Platform subdomain auto-binding (PD8.4): every provisioned company
        // gets {slug}<company_domain_suffix> bound in the central table.
        // Idempotent — existing bindings are left untouched.
        $this->ensureAutoBoundDomain($companyId, $tenantId ?? '', $companyName);

        event(new CompanyDatabaseProvisioned($companyId, $tenantId ?? '', 'creating', 'Creating database...'));

        $dbCreated = $this->create($companyId, $tenantId);

        if (! $dbCreated && $this->isFullyProvisioned($companyId, $tenantId)) {
            event(new CompanyDatabaseProvisioned($companyId, $tenantId ?? '', 'complete', 'Database already provisioned'));

            return;
        }

        if (! $dbCreated) {
            // The database exists but is not fully provisioned: the usual
            // cause is a module (or a new marker migration) that shipped
            // AFTER this company was built, so the pending set contains
            // unrecorded additions. Repair in place with a delta migrate —
            // a half-migrated (broken) schema is still incomplete afterwards
            // and only then gets dropped and rebuilt from a clean slate.
            $this->migrate($companyId, $tenantId);

            if ($this->isFullyProvisioned($companyId, $tenantId)) {
                $this->seed($companyId, $tenantId, $companyName);

                $this->tenantProvisioningService->installSystemModulesForCompany(
                    $tenantId ?? (tenancy()->tenant?->id ?? ''),
                    $companyId,
                );

                $this->seedCategoryDefaults($tenantId ?? (tenancy()->tenant?->id ?? ''), $companyId);

                event(new CompanyDatabaseProvisioned($companyId, $tenantId ?? '', 'complete', 'Database provisioned successfully'));

                return;
            }

            $this->drop($companyId, $tenantId);
            $this->create($companyId, $tenantId);
        }

        event(new CompanyDatabaseProvisioned($companyId, $tenantId ?? '', 'migrating', 'Running migrations...'));
        $this->migrate($companyId, $tenantId);

        event(new CompanyDatabaseProvisioned($companyId, $tenantId ?? '', 'seeding', 'Seeding database...'));
        $this->seed($companyId, $tenantId, $companyName);

        // Seed system-module install rows for this tenant (idempotent) so the
        // manifest exposes bundled apps from the moment the company exists.
        $this->tenantProvisioningService->installSystemModulesForCompany(
            $tenantId ?? (tenancy()->tenant?->id ?? ''),
            $companyId,
        );

        $this->seedCategoryDefaults($tenantId ?? (tenancy()->tenant?->id ?? ''), $companyId);

        event(new CompanyDatabaseProvisioned($companyId, $tenantId ?? '', 'complete', 'Database provisioned successfully'));
    }

    /**
     * Seed tenant install rows for the company category's default modules
     * (S0 category enablement). The category is read from the tenant DB.
     */
    protected function seedCategoryDefaults(string $tenantId, int $companyId): void
    {
        $category = DB::connection('tenant')
            ->table('companies')
            ->where('id', $companyId)
            ->value('category');

        $this->tenantProvisioningService->installCategoryDefaultsForCompany(
            $tenantId,
            $companyId,
            $category !== null ? (string) $category : null,
        );
    }

    /**
     * Auto-bind the platform subdomain for a freshly provisioned company.
     *
     * The domain is derived from the company name and lives in the CENTRAL
     * `company_domains` table (host resolution runs pre-tenancy). A binding is
     * skipped when the slug is empty or the exact host is already registered
     * (tenant `domains` or another company domain) — the admin surface owns
     * collision handling.
     */
    protected function ensureAutoBoundDomain(int $companyId, string $tenantId, ?string $companyName): void
    {
        if (! $companyName || $tenantId === '') {
            return;
        }

        $slug = (string) str($companyName)->slug('-');

        if ($slug === '') {
            return;
        }

        $domain = $slug.config('tenancy.company_domain_suffix', '.ibiz2.test');

        $central = DB::connection(config('tenancy.database.central_connection'));

        $taken = $central->table('domains')->where('domain', $domain)->exists()
            || $central->table('company_domains')->where('domain', $domain)->exists();

        if (! $taken) {
            $central->table('company_domains')->updateOrInsert(
                ['tenant_id' => $tenantId, 'company_id' => $companyId],
                ['domain' => $domain, 'created_at' => now(), 'updated_at' => now()],
            );
        }

        // Local dev: also bind the {slug}.localhost twin so the company is
        // reachable via `npm run dev` without Herd/DNS (browsers resolve
        // *.localhost natively). Production never gets the .localhost twin.
        if (app()->environment('local')) {
            $this->bindLocalhostTwin($central, $tenantId, $companyId, $slug);
        }
    }

    /**
     * Bind a {slug}.localhost company-domain twin for local development.
     * Keyed on the unique `domain` column so the twin gets its own row without
     * clobbering the primary (tenant_id, company_id) binding.
     */
    protected function bindLocalhostTwin(mixed $central, string $tenantId, int $companyId, string $slug): void
    {
        $domain = $slug.'.localhost';

        $taken = $central->table('domains')->where('domain', $domain)->exists()
            || $central->table('company_domains')->where('domain', $domain)->exists();

        if ($taken) {
            return;
        }

        $central->table('company_domains')->updateOrInsert(
            ['domain' => $domain],
            ['tenant_id' => $tenantId, 'company_id' => $companyId, 'created_at' => now(), 'updated_at' => now()],
        );
    }

    /**
     * Check whether the company database has had every migration in the
     * company migration set applied. A migrations table with rows is not
     * enough — a failed run leaves it populated but incomplete.
     */
    public function isFullyProvisioned(int $companyId, ?string $tenantId = null): bool
    {
        $databaseName = $this->databaseName($companyId, $tenantId);

        try {
            // Count unique migration filenames across the company set.
            // The migrator deduplicates by filename, so each migration is
            // counted once even if referenced from multiple paths.
            $expected = [];
            foreach ($this->companyMigrationPaths() as $path) {
                foreach (glob($path.'/*_*.php') as $file) {
                    $expected[basename($file, '.php')] = true;
                }
            }

            $rows = DB::connection('tenant')->select(
                "SELECT COUNT(*) AS cnt FROM `{$databaseName}`.`migrations`"
            );

            $applied = count($rows) > 0 ? (int) $rows[0]->cnt : 0;

            return $applied >= count($expected);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Check whether the company database has already been provisioned
     * (i.e. the migrations table exists and has at least one entry).
     */
    public function isDatabaseProvisioned(int $companyId, ?string $tenantId = null): bool
    {
        $databaseName = $this->databaseName($companyId, $tenantId);

        try {
            $results = DB::connection('tenant')->select(
                'SELECT COUNT(*) AS cnt FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?',
                [$databaseName, 'migrations']
            );

            if (count($results) === 0 || (int) $results[0]->cnt === 0) {
                return false;
            }

            $rows = DB::connection('tenant')->select(
                "SELECT COUNT(*) AS cnt FROM `{$databaseName}`.`migrations`"
            );

            return count($rows) > 0 && (int) $rows[0]->cnt > 0;
        } catch (\Throwable) {
            return false;
        }
    }
}
