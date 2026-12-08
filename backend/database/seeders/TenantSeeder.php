<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Package;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Accounting\CompanyAccountingBootstrapService;
use App\Services\Company\CompanyDemoUserProvisioner;
use App\Services\Company\CompanyInitialSetupService;
use App\Services\Tenancy\CompanyDatabaseManager;
use App\Services\Tenancy\TenantDatabaseManager;
use App\Services\Tenancy\TenantProvisioningService;
use Ibiz\Modules\Masters\Services\TaxCategoryDefaultService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\Console\Helper\ProgressBar;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Seeds three demo tenants (tenant1..tenant3) on *.ibiz2.test domains with
 * 1-4 fully provisioned companies each. tenant1 additionally carries one
 * company per industry category (see CompanyCategorySeeder) and installs each
 * company's related vertical module package via `module:install`.
 *
 * Mirrors TenantController@store + TenantController@provision: explicit
 * tenant-tier database provisioning (create/migrate/seed), then per company â€”
 * company row in the tenant database, company database provisioning, default
 * tax categories, and initial setup (branch / fiscal year / accounting
 * bootstrap).
 *
 * Mobile / tenant-mode credentials per demo tenant (username / password):
 *   tenant1 -> admin / password (domains tenant1.ibiz2.test, tenant1.localhost)
 *   tenant2 -> admin / password
 *   tenant3 -> admin / password
 * Set the tenant domain in the mobile env (`tenant` field) and log in with a
 * tenant-tier admin; company-tier employees stay employee / password123.
 *
 * Idempotent: existing tenants/companies are updated/reused instead of
 * duplicated, and both database managers skip already-provisioned databases.
 *
 * Run standalone: php artisan db:seed --class=TenantSeeder
 * (requires PackageSeeder to have run so package lookups resolve)
 */
class TenantSeeder extends Seeder
{
    /**
     * Live console progress bar (tenant/company DB provisioning + module
     * installs). Null when the seeder is invoked without an Artisan command
     * (e.g. unit tests).
     */
    protected ?ProgressBar $progressBar = null;

    public function __construct(
        protected TenantDatabaseManager $tenantDatabaseManager,
        protected CompanyDatabaseManager $companyDatabaseManager,
        protected TenantProvisioningService $tenantProvisioningService,
    ) {}

    public function run(): void
    {
        // Provisioning a full demo set (3 tenants + one company DB per industry
        // category — 16 company DBs) runs migrations and seeders per database
        // and routinely exceeds several minutes. Lift the limit entirely; the
        // seeder is a one-shot dev/provisioning command with a live progress
        // bar, not a request-scoped path.
        set_time_limit(0);

        // The category→module bundle and the app/party-type/report catalogs are
        // prerequisites for category-aware provisioning (each demo company must
        // get its vertical's modules). Re-seed them idempotently so a standalone
        // `db:seed --class=TenantSeeder` honors categories without requiring the
        // full DatabaseSeeder to have run first.
        $this->call([
            AppModuleSeeder::class,
            ModuleCategorySeeder::class,
            PartyTypeSeeder::class,
            ReportDefinitionSeeder::class,
            DashboardWidgetSeeder::class,
        ]);

        $this->bootProgressBar($this->countProvisioningSteps());

        // tenant id => module key => company ids that need the module package.
        /** @var array<string, array<string, array<int, int>>> $moduleTargets */
        $moduleTargets = [];

        // Slow company-DB provisioning jobs collected across every tenant. The
        // row-creation phase (tenant + company rows, domains, admin users) runs
        // first and is cheap; provisioning the company databases (~200
        // migrations + seeders each) is the expensive part and is fanned out to
        // bounded parallel workers below.
        /** @var array<int, array{tenant_id: string, company_name: string, label: string}> $provisionJobs */
        $provisionJobs = [];

        try {
            foreach ($this->definitions() as $definition) {
                $tenant = $this->seedTenant($definition);
                $this->advanceProgress('Tenant DB ['.$this->tenantDatabaseManager->databaseName($tenant->id).']');

                tenancy()->initialize($tenant);

                try {
                    foreach ($definition['companies'] as $companyData) {
                        $company = $this->createCompanyRow($tenant, $companyData);

                        foreach (self::moduleKeysForCategory($company->category) as $moduleKey) {
                            $moduleTargets[$tenant->id][$moduleKey][] = (int) $company->id;
                        }

                        $provisionJobs[] = [
                            'tenant_id' => $tenant->id,
                            'company_name' => (string) $company->name,
                            'label' => 'Company DB ['.$this->companyDatabaseManager->databaseName((int) $company->id, $tenant->id).'] '.$company->name,
                        ];
                    }

                    $this->seedTenantAdmin($definition);
                } finally {
                    config(['tenant.company_id' => null]);
                    tenancy()->end();
                }
            }

            // Provision every company database (parallel workers when enabled).
            $this->provisionCompanyDatabases($provisionJobs);

            // Install each company's category module packages after tenancy has
            // ended — `module:install` initializes/ends tenancy itself.
            $this->installCompanyModulePackages($moduleTargets);
        } finally {
            $this->finishProgressBar();
        }
    }

    /**
     * Provision the collected company databases.
     *
     * Runs N isolated child processes (`tenants:provision-company`) so several
     * company DBs migrate/seed concurrently — tenancy and the `company`
     * connection are process-global, so real parallelism needs separate OS
     * processes, not async tasks. A single worker (or `< 2` jobs) runs in-process
     * to avoid process-spawn overhead. Each worker's success/failure is printed
     * as it finishes and the shared progress bar advances per company.
     *
     * @param  array<int, array{tenant_id: string, company_name: string, label: string}>  $jobs
     */
    protected function provisionCompanyDatabases(array $jobs): void
    {
        if ($jobs === []) {
            return;
        }

        $workers = $this->resolveWorkerCount(count($jobs));

        if ($workers < 2) {
            foreach ($jobs as $job) {
                $this->seedCompanyByName($job['tenant_id'], $job['company_name']);
                $this->advanceProgress($job['label']);
            }

            return;
        }

        $this->progressLine('Provisioning '.count($jobs)." company database(s) with {$workers} parallel worker(s)...");

        $queue = array_values($jobs);
        $running = [];
        $failed = 0;

        while ($queue !== [] || $running !== []) {
            while (count($running) < $workers && $queue !== []) {
                $job = array_shift($queue);
                $running[] = $this->startProvisionProcess($job);
            }

            foreach ($running as $index => $process) {
                if ($process->isRunning()) {
                    continue;
                }

                if (! $this->collectProvisionProcess($process)) {
                    $failed++;
                }

                unset($running[$index]);
            }

            $running = array_values($running);

            if ($running !== []) {
                usleep(100_000);
            }
        }

        if ($failed > 0) {
            $this->progressLine("{$failed} company database(s) failed to provision — see the errors above.", 'warn');
        }
    }

    /**
     * Start one `tenants:provision-company` child process for a company job.
     *
     * @param  array{tenant_id: string, company_name: string, label: string}  $job
     */
    protected function startProvisionProcess(array $job): Process
    {
        $command = [
            PHP_BINARY,
            base_path('artisan'),
            'tenants:provision-company',
            $job['tenant_id'],
            $job['company_name'],
            '--json',
            '--no-interaction',
        ];

        $process = new Process($command, base_path());
        $process->setTimeout(null);

        // Provisioning broadcasts CompanyDatabaseProvisioned events; with a
        // realtime connection configured but no Reverb server reachable the
        // broadcast throws ("Pusher error: cURL error 7") and aborts the child.
        // The batch seeder no-ops broadcasting for its own process
        // (SeedCleanTestEnvironment) — child processes don't inherit that, so
        // force it here as an env override.
        $process->setEnv(['BROADCAST_CONNECTION' => 'null']);

        $process->start();

        return $process;
    }

    /**
     * Report the outcome of a finished child process and advance the bar.
     * Returns true on success.
     */
    protected function collectProvisionProcess(Process $process): bool
    {
        $payload = $this->lastJsonLine($process->getOutput());

        if ($process->isSuccessful() && ($payload['ok'] ?? false) === true) {
            $this->advanceProgress('Company DB provisioned: '.($payload['company_name'] ?? '?'));

            return true;
        }

        $error = $payload['error'] ?? (trim($process->getErrorOutput()) ?: 'unknown error');
        $this->progressLine('Company provisioning failed: '.$error, 'warn');
        $this->advanceProgress('Company DB failed');

        return false;
    }

    /**
     * Parse the last JSON object printed by a child process.
     *
     * @return array<string, mixed>
     */
    protected function lastJsonLine(string $output): array
    {
        foreach (array_reverse(preg_split('/\R/', trim($output)) ?: []) as $line) {
            $line = trim($line);

            if ($line === '' || $line[0] !== '{') {
                continue;
            }

            $decoded = json_decode($line, true);

            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return [];
    }

    /**
     * Number of parallel provisioning workers. Defaults to the available CPU
     * count (capped), overridable via SEED_COMPANY_WORKERS. Set to 1 to force
     * the in-process path.
     */
    protected function resolveWorkerCount(int $jobs): int
    {
        $configured = getenv('SEED_COMPANY_WORKERS');

        if ($configured !== false && $configured !== '') {
            $workers = (int) $configured;
        } else {
            $cpu = $this->cpuCount();
            // Cap below the core count: each worker runs migrations against the
            // same MySQL instance, so oversubscribing disk/DB just adds
            // contention without throughput.
            $workers = max(1, min(6, (int) floor($cpu * 0.75)));
        }

        return max(1, min($workers, $jobs));
    }

    /**
     * Best-effort logical CPU count for worker sizing.
     */
    protected function cpuCount(): int
    {
        $fromEnv = getenv('NUMBER_OF_PROCESSORS');

        if ($fromEnv !== false && (int) $fromEnv > 0) {
            return (int) $fromEnv;
        }

        if (function_exists('shell_exec')) {
            if (PHP_OS_FAMILY === 'Windows') {
                $out = @shell_exec('echo %NUMBER_OF_PROCESSORS%');
            } else {
                $out = @shell_exec('nproc');
            }

            if (is_string($out) && (int) trim($out) > 0) {
                return (int) trim($out);
            }
        }

        return 4;
    }

    /**
     * Total progress-bar steps: one per tenant DB, company DB and module
     * package install.
     */
    protected function countProvisioningSteps(): int
    {
        $steps = 0;

        foreach ($this->definitions() as $definition) {
            $steps += 1; // tenant database

            $steps += count($definition['companies']); // company databases

            $modules = [];

            foreach ($definition['companies'] as $companyData) {
                foreach (self::moduleKeysForCategory($companyData['category'] ?? null) as $moduleKey) {
                    $modules[$moduleKey] = true;
                }
            }

            $steps += count($modules); // module package installs
        }

        return $steps;
    }

    /**
     * Create the live progress bar on the running console command's output.
     * No-op when the seeder runs without a command (unit tests).
     */
    protected function bootProgressBar(int $total): void
    {
        $output = $this->command?->getOutput();

        if ($output === null) {
            return;
        }

        $bar = $output->createProgressBar(max(1, $total));
        $bar->setFormat(' %current%/%max% [%bar%] %percent:3s%%  %message%');
        $bar->setMessage('Starting platform seeding...');
        $bar->setRedrawFrequency(1);
        $bar->start();

        $this->progressBar = $bar;
    }

    /**
     * Advance the progress bar, labelling the database step just completed.
     */
    protected function advanceProgress(string $message): void
    {
        if ($this->progressBar === null) {
            return;
        }

        $this->progressBar->setMessage($message);
        $this->progressBar->advance();
    }

    protected function finishProgressBar(): void
    {
        if ($this->progressBar === null) {
            return;
        }

        $this->progressBar->setMessage('Platform seeding complete.');
        $this->progressBar->finish();
        $this->command?->getOutput()->newLine();
        $this->progressBar = null;
    }

    /**
     * Print a line without corrupting an in-flight progress bar.
     */
    protected function progressLine(string $message, string $level = 'info'): void
    {
        if ($this->progressBar === null) {
            if ($level === 'warn') {
                $this->command?->warn($message);
            } else {
                $this->command?->info($message);
            }

            return;
        }

        $this->progressBar->clear();
        $this->command?->getOutput()->writeln('  '.$message);
        $this->progressBar->display();
    }

    /**
     * Vertical module packages bundled to a company category. Categories
     * without a dedicated package (retail, factory, consultancy) rely on the
     * universal modules (sales, inventory, accounting, masters, tax, reports).
     *
     * @var array<string, array<int, string>>
     */
    public const CATEGORY_MODULES = [
        'hospital' => ['hospital'],
        'school' => ['school'],
        'pharmacy' => ['pharmacy'],
        'logistics' => ['logistics'],
        'manufacturing' => ['manufacturing'],
        'hospitality' => ['hospitality'],
        'cafe' => ['cafe'],
        'bar' => ['bar'],
        'gaming_zone' => ['gaming-zone'],
    ];

    /**
     * Module package keys related to a company category (empty for universal
     * categories such as retail / factory / consultancy).
     *
     * @return array<int, string>
     */
    public static function moduleKeysForCategory(?string $category): array
    {
        if ($category === null || $category === '') {
            return [];
        }

        return self::CATEGORY_MODULES[$category] ?? [];
    }

    /**
     * Install each company's category module packages via `module:install`,
     * scoped to the owning tenant and company. Idempotent — an already installed
     * package only re-registers its install rows.
     *
     * @param  array<string, array<string, array<int, int>>>  $moduleTargets
     */
    protected function installCompanyModulePackages(array $moduleTargets): void
    {
        foreach ($moduleTargets as $tenantId => $modules) {
            foreach ($modules as $moduleKey => $companyIds) {
                $companyIds = array_values(array_unique($companyIds));

                $exitCode = Artisan::call('module:install', [
                    'key' => $moduleKey,
                    '--tenant' => [$tenantId],
                    '--companies' => array_map('strval', $companyIds),
                ]);

                if ($exitCode === 0) {
                    $this->progressLine("Installed module package [{$moduleKey}] for tenant [{$tenantId}] company/companies: ".implode(', ', $companyIds).'.');
                } else {
                    $this->progressLine("Module package [{$moduleKey}] install failed for tenant [{$tenantId}] (exit {$exitCode}); run `php artisan module:install {$moduleKey} --tenant={$tenantId}` manually.", 'warn');
                }

                $this->advanceProgress("Module [{$moduleKey}] tenant [{$tenantId}]");
            }
        }
    }

    /**
     * Demo dataset: three tenants with 1-4 companies each.
     *
     * @return array<int, array{id: string, domain: string, domain_localhost: string, name: string, package: string, admin_username: string, admin_password: string, companies: array<int, array<string, null|string>>}>
     */
    protected function definitions(): array
    {
        return [
            [
                'id' => 'tenant1',
                'domain' => 'tenant1.ibiz2.test',
                'domain_localhost' => 'tenant1.localhost',
                'name' => 'ABC Accounting Services',
                'package' => 'premium',
                'admin_username' => 'admin',
                'admin_password' => 'password',
                'companies' => [
                    [
                        'name' => 'Himalayan Traders',
                        'alias' => 'himalayan-traders',
                        'date_type' => 'AD',
                        'category' => 'retail',
                        'country' => 'Nepal',
                        'state' => 'Bagmati',
                        'city' => 'Kathmandu',
                        'email' => 'info@himalayantraders.test',
                        'phone_number' => '01-4445556',
                    ],
                    [
                        'name' => 'Everest Retail Pvt. Ltd.',
                        'alias' => 'everest-retail',
                        'date_type' => 'BS',
                        'category' => 'retail',
                        'country' => 'Nepal',
                        'state' => 'Bagmati',
                        'city' => 'Lalitpur',
                        'email' => 'info@everestretail.test',
                        'phone_number' => '01-5556677',
                    ],
                    [
                        'name' => 'Kathmandu Distribution',
                        'alias' => 'kathmandu-distribution',
                        'date_type' => 'AD',
                        'category' => 'logistics',
                        'country' => 'Nepal',
                        'state' => 'Bagmati',
                        'city' => 'Kathmandu',
                        'email' => 'info@kathmandudistribution.test',
                        'phone_number' => '01-6667788',
                    ],
                    [
                        'name' => 'Bhaktapur Handicrafts',
                        'alias' => 'bhaktapur-handicrafts',
                        'date_type' => 'BS',
                        'category' => 'manufacturing',
                        'country' => 'Nepal',
                        'state' => 'Bagmati',
                        'city' => 'Bhaktapur',
                        'email' => 'info@bhaktapurhandicrafts.test',
                        'phone_number' => '01-7778899',
                    ],
                    // One company per remaining industry category so tenant1
                    // exercises every category -> module package bundle.
                    [
                        'name' => 'Patan General Hospital',
                        'alias' => 'patan-general-hospital',
                        'date_type' => 'AD',
                        'category' => 'hospital',
                        'country' => 'Nepal',
                        'state' => 'Bagmati',
                        'city' => 'Lalitpur',
                        'email' => 'info@patangeneralhospital.test',
                        'phone_number' => '01-5001001',
                    ],
                    [
                        'name' => 'Bluebird Academy',
                        'alias' => 'bluebird-academy',
                        'date_type' => 'BS',
                        'category' => 'school',
                        'country' => 'Nepal',
                        'state' => 'Bagmati',
                        'city' => 'Kathmandu',
                        'email' => 'info@bluebirdacademy.test',
                        'phone_number' => '01-5001002',
                    ],
                    [
                        'name' => 'Hetauda Cement Factory',
                        'alias' => 'hetauda-cement-factory',
                        'date_type' => 'AD',
                        'category' => 'factory',
                        'country' => 'Nepal',
                        'state' => 'Bagmati',
                        'city' => 'Hetauda',
                        'email' => 'info@hetaudacementfactory.test',
                        'phone_number' => '057-5001003',
                    ],
                    [
                        'name' => 'Insight Consulting Partners',
                        'alias' => 'insight-consulting-partners',
                        'date_type' => 'AD',
                        'category' => 'consultancy',
                        'country' => 'Nepal',
                        'state' => 'Bagmati',
                        'city' => 'Kathmandu',
                        'email' => 'info@insightconsultingpartners.test',
                        'phone_number' => '01-5001004',
                    ],
                    [
                        'name' => 'Kathmandu Pharmacy',
                        'alias' => 'kathmandu-pharmacy',
                        'date_type' => 'BS',
                        'category' => 'pharmacy',
                        'country' => 'Nepal',
                        'state' => 'Bagmati',
                        'city' => 'Kathmandu',
                        'email' => 'info@kathmandupharmacy.test',
                        'phone_number' => '01-5001005',
                    ],
                    [
                        'name' => 'Annapurna Hospitality',
                        'alias' => 'annapurna-hospitality',
                        'date_type' => 'AD',
                        'category' => 'hospitality',
                        'country' => 'Nepal',
                        'state' => 'Gandaki',
                        'city' => 'Pokhara',
                        'email' => 'info@annapurnahospitality.test',
                        'phone_number' => '061-5001006',
                    ],
                    [
                        'name' => 'Thamel Cafe & Restaurant',
                        'alias' => 'thamel-cafe-restaurant',
                        'date_type' => 'BS',
                        'category' => 'cafe',
                        'country' => 'Nepal',
                        'state' => 'Bagmati',
                        'city' => 'Kathmandu',
                        'email' => 'info@thamelcaferestaurant.test',
                        'phone_number' => '01-5001007',
                    ],
                    [
                        'name' => 'Durbar Bar & Lounge',
                        'alias' => 'durbar-bar-lounge',
                        'date_type' => 'AD',
                        'category' => 'bar',
                        'country' => 'Nepal',
                        'state' => 'Bagmati',
                        'city' => 'Kathmandu',
                        'email' => 'info@durbarbarlounge.test',
                        'phone_number' => '01-5001008',
                    ],
                    [
                        'name' => 'PlayArena Gaming Zone',
                        'alias' => 'playarena-gaming-zone',
                        'date_type' => 'BS',
                        'category' => 'gaming_zone',
                        'country' => 'Nepal',
                        'state' => 'Bagmati',
                        'city' => 'Kathmandu',
                        'email' => 'info@playarenagamingzone.test',
                        'phone_number' => '01-5001009',
                    ],
                ],
            ],
            [
                'id' => 'tenant2',
                'domain' => 'tenant2.ibiz2.test',
                'domain_localhost' => 'tenant2.localhost',
                'name' => 'XYZ Business Group',
                'package' => 'standard',
                'admin_username' => 'admin',
                'admin_password' => 'password',
                'companies' => [
                    [
                        'name' => 'Pokhara Enterprises',
                        'alias' => 'pokhara-enterprises',
                        'date_type' => 'AD',
                        'category' => 'consultancy',
                        'country' => 'Nepal',
                        'state' => 'Gandaki',
                        'city' => 'Pokhara',
                        'email' => 'info@pokharaenterprises.test',
                        'phone_number' => '061-123456',
                    ],
                    [
                        'name' => 'Butwal Trade House',
                        'alias' => 'butwal-trade-house',
                        'date_type' => 'BS',
                        'category' => 'factory',
                        'country' => 'Nepal',
                        'state' => 'Lumbini',
                        'city' => 'Butwal',
                        'email' => 'info@butwaltradehouse.test',
                        'phone_number' => '071-654321',
                    ],
                ],
            ],
            [
                'id' => 'tenant3',
                'domain' => 'tenant3.ibiz2.test',
                'domain_localhost' => 'tenant3.localhost',
                'name' => 'Demo Sole Trader',
                'package' => 'basic',
                'admin_username' => 'admin',
                'admin_password' => 'password',
                'companies' => [
                    [
                        'name' => 'Dharan Manufacturing',
                        'alias' => 'dharan-manufacturing',
                        'date_type' => 'AD',
                        'category' => 'manufacturing',
                        'country' => 'Nepal',
                        'state' => 'Koshi',
                        'city' => 'Dharan',
                        'email' => 'info@dharanmanufacturing.test',
                        'phone_number' => '025-987654',
                    ],
                ],
            ],
        ];
    }

    /**
     * Create or update the tenant record, its domain, and the tenant-tier
     * database (foundation + shared tables, seeded).
     */
    protected function seedTenant(array $definition): Tenant
    {
        $package = Package::where('name', $definition['package'])->first();

        $attributes = [
            'id' => $definition['id'],
            'name' => $definition['name'],
            'package_id' => $package?->id,
            'package_expires_at' => now()->addYear(),
            'is_active' => true,
            'max_users' => $package?->max_users ?? 5,
            'max_companies' => count($definition['companies']),
            'max_storage_mb' => $package?->max_storage_mb ?? 1000,
        ];

        $tenant = Tenant::find($definition['id']);

        if ($tenant) {
            $tenant->fill($attributes)->save();
            $this->tenantDatabaseManager->provision($tenant->id);
            $this->bindTenantDomains($tenant, $definition);
            $this->tenantProvisioningService->installSystemModulesForTenant($tenant->id);
            $this->progressLine("Updated tenant [{$tenant->id}] with domain [{$definition['domain']}].");

            return $tenant;
        }

        // Provision the tenant database first, then create the record with
        // stancl model events suppressed â€” mirrors TenantController@store so
        // the TenantCreated job pipeline does not re-run CreateDatabase
        // against the freshly created schema.
        $this->tenantDatabaseManager->provision($definition['id']);

        $tenant = Tenant::withoutEvents(function () use ($attributes, $definition): Tenant {
            $tenant = Tenant::create($attributes);
            $this->bindTenantDomains($tenant, $definition);
            $this->tenantProvisioningService->installSystemModulesForTenant($tenant->id);

            return $tenant;
        });

        $this->progressLine("Created tenant [{$tenant->id}] with domain [{$definition['domain']}].");

        return $tenant;
    }

    /**
     * Seed a tenant-tier admin user used for mobile tenant-mode logins.
     * Written to the tenant `users` table with can_manage_all_companies so
     * the login response lists every company via AssignedCompaniesResolver,
     * and assigned the Super Admin role for the full permission set.
     * Idempotent via firstOrCreate on the unique username.
     *
     * @param  array{id: string, admin_username?: string, admin_password?: string}  $definition
     */
    protected function seedTenantAdmin(array $definition): void
    {
        $username = $definition['admin_username'] ?? 'admin';

        $attributes = [
            'name' => 'Tenant Admin',
            'username' => $username,
            'email' => $username.'@'.$definition['id'].'.local',
            // Plaintext — hashed once by the User `hashed` cast.
            'password' => $definition['admin_password'] ?? 'password',
            'is_active' => true,
            'can_manage_all_companies' => true,
        ];

        User::on('tenant')->firstOrCreate(['username' => $username], $attributes);

        // Assign the Super Admin role so the tenant admin holds every
        // permission. The role exists in the tenant DB (seeded by
        // RolePermissionSeeder via TenantDatabaseSeeder) — resolve it on the
        // tenant connection and pass the instance so the pivot insert uses the
        // tenant connection too.
        try {
            $role = Role::on('tenant')->where('name', 'Super Admin')->first();

            if ($role) {
                User::on('tenant')->where('username', $username)->first()?->assignRole($role);
            }
        } catch (Throwable) {
            // Role may not exist yet — fail silently; the admin can still log
            // in but won't see permission-gated apps.
        }

        // Clear the Spatie permission cache so subsequent API calls pick up
        // the new role assignment immediately.
        try {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        } catch (Throwable) {
            // Not critical if the registrar is not yet booted.
        }

        $this->progressLine("Seeded tenant admin [{$username}] for [{$definition['id']}].");
    }

    /**
     * Bind both the production-style domain and the dev `.localhost` twin so
     * the tenant is reachable via `npm run dev` (browsers resolve *.localhost
     * natively) without Herd/DNS entries.
     */
    protected function bindTenantDomains(Tenant $tenant, array $definition): void
    {
        $domains = array_values(array_filter([
            $definition['domain'] ?? null,
            $definition['domain_localhost'] ?? null,
        ]));

        foreach ($domains as $domain) {
            $tenant->domains()->firstOrCreate(['domain' => $domain]);
        }
    }

    /**
     * Create the company row (if missing), provision its dedicated company
     * database, and run the same post-provision setup as the API flow:
     * default tax categories plus branch/fiscal-year/accounting bootstrap.
     *
     * @param  array<string, null|string>  $data
     */
    /**
     * Create (or reuse) the tenant-DB company row only — no database
     * provisioning. The expensive provisioning is dispatched separately so it
     * can run in parallel worker processes.
     *
     * @param  array<string, null|string>  $data
     */
    protected function createCompanyRow(Tenant $tenant, array $data): Company
    {
        $company = Company::withoutGlobalScope('tenant_filter')
            ->where('name', $data['name'])
            ->first();

        if ($company) {
            $this->progressLine("Verified company [{$company->name}] for tenant [{$tenant->id}] (category: ".($company->category ?? 'none').').');

            return $company;
        }

        $company = Company::create($data + ['is_active' => true]);
        $this->progressLine("Created company [{$company->name}] for tenant [{$tenant->id}] (category: ".($company->category ?? 'none').').');

        return $company;
    }

    /**
     * Provision a company's database by name (sequential fallback path).
     */
    protected function seedCompanyByName(string $tenantId, string $companyName): void
    {
        $tenant = Tenant::find($tenantId);

        if ($tenant === null) {
            return;
        }

        tenancy()->initialize($tenant);

        try {
            $company = Company::withoutGlobalScope('tenant_filter')
                ->where('name', $companyName)
                ->first();

            if ($company === null) {
                return;
            }

            $this->seedCompany($tenant, [
                'name' => $company->name,
                'alias' => $company->alias,
                'category' => $company->category,
            ]);
        } finally {
            config(['tenant.company_id' => null]);
            tenancy()->end();
        }
    }

    protected function seedCompany(Tenant $tenant, array $data): Company
    {
        $company = Company::withoutGlobalScope('tenant_filter')
            ->where('name', $data['name'])
            ->first();

        if ($company) {
            $action = 'Verified';
        } else {
            $company = Company::create($data + ['is_active' => true]);
            $action = 'Created';
        }

        $this->companyDatabaseManager->provision((int) $company->id, $tenant->id, $company->name);

        // Re-establish the company connection so CompanyScoped models (e.g.
        // TaxCategory) resolve to the correct company database. The bare
        // config(['tenant.company_id' => ...]) alone is insufficient â€” the
        // company connection must be cloned from the tenant connection config
        // with the company database name, mirroring CompanyContextResolver.
        $this->companyDatabaseManager->setCompanyConnection((int) $company->id, $tenant->id);
        config(['tenant.company_id' => $company->id]);

        app(TaxCategoryDefaultService::class)->ensureForCompany($company);

        try {
            app(CompanyInitialSetupService::class)->ensureTransactionReady($company);
        } catch (Throwable) {
            app(CompanyAccountingBootstrapService::class)->ensureForCompany($company);
        }

        $this->seedCompanyUsers($company, $tenant);

        $this->progressLine("{$action} company [{$company->name}] for tenant [{$tenant->id}] (category: ".($company->category ?? 'none').').');

        return $company;
    }

    /**
     * Seed a demo employee (company-DB user) per company so company-domain
     * logins have a credential to authenticate with. Employee isolation is by
     * database, so the same username is reused per company; the company
     * context is already active (config('tenant.company_id') set by
     * seedCompany). Idempotent via firstOrCreate on the unique username.
     *
     * Login on a company host (e.g. company1.ibiz2.test) with:
     *   username: employee
     *   password: password123
     */
    protected function seedCompanyUsers(Company $company, Tenant $tenant): void
    {
        app(CompanyDemoUserProvisioner::class)->ensure($company, $tenant);

        $this->progressLine("Seeded company user [employee] for [{$company->name}].");
    }
}
