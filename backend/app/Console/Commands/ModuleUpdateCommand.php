<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\AppModule;
use App\Models\Tenant;
use App\Services\Tenancy\CompanyDatabaseManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

class ModuleUpdateCommand extends Command
{
    protected $signature = 'module:update
                            {key : Module key from app_modules.key}
                            {--path= : Base path to the module package (auto-detected when omitted)}';

    protected $description = 'Update a module: run pending migrations on all applicable tiers.';

    public function handle(): int
    {
        $key = $this->argument('key');
        $module = AppModule::query()->where('key', $key)->first();

        if (! $module) {
            $this->error("Module [{$key}] not found in app_modules.");

            return self::FAILURE;
        }

        $basePath = $this->option('path')
            ?: $this->locateModule($key);

        if (! $basePath || ! is_dir($basePath)) {
            $this->error("Module package path not found for [{$key}]. Pass --path.");

            return self::FAILURE;
        }

        $this->line("Updating module [{$key}]...");

        $tiers = [];

        foreach (['central', 'tenant', 'company'] as $tier) {
            if (is_dir("{$basePath}/database/migrations/{$tier}")) {
                $tiers[$tier] = "{$basePath}/database/migrations/{$tier}";
            }
        }

        if (empty($tiers)) {
            $this->info('No migration directories found — nothing to update.');

            return self::SUCCESS;
        }

        // Central tier
        if (isset($tiers['central'])) {
            Artisan::call('migrate', [
                '--path' => $tiers['central'],
                '--realpath' => true,
                '--force' => true,
            ]);
            $this->line('  [central] migrations applied.');
        }

        // Tenant tier
        if (isset($tiers['tenant'])) {
            foreach (Tenant::query()->where('is_active', true)->get() as $tenant) {
                tenancy()->initialize($tenant);

                try {
                    Artisan::call('migrate', [
                        '--path' => $tiers['tenant'],
                        '--realpath' => true,
                        '--force' => true,
                    ]);
                } finally {
                    tenancy()->end();
                }
            }
            $this->line('  [tenant] migrations applied.');
        }

        // Company tier
        if (isset($tiers['company'])) {
            foreach (Tenant::query()->where('is_active', true)->get() as $tenant) {
                tenancy()->initialize($tenant);

                try {
                    $companyIds = DB::connection('tenant')->table('companies')->pluck('id');

                    foreach ($companyIds as $companyId) {
                        app(CompanyDatabaseManager::class)
                            ->setCompanyConnection((int) $companyId, $tenant->id);

                        Artisan::call('migrate', [
                            '--database' => 'company',
                            '--path' => $tiers['company'],
                            '--realpath' => true,
                            '--force' => true,
                        ]);
                    }
                } finally {
                    tenancy()->end();
                }
            }
            $this->line('  [company] migrations applied.');
        }

        $this->info("Module [{$key}] updated.");

        return self::SUCCESS;
    }

    protected function locateModule(string $key): ?string
    {
        $devPath = base_path("packages/modules/{$key}");

        if (is_dir($devPath)) {
            return $devPath;
        }

        foreach (glob(base_path('vendor/*/*'), GLOB_ONLYDIR) as $dir) {
            if (is_file("{$dir}/payloads/module.yaml")) {
                return $dir;
            }
        }

        return null;
    }
}
