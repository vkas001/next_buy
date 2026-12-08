<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use Illuminate\Console\Command;

class DevDestroySmokeTenant extends Command
{
    protected $signature = 'dev:destroy-smoke-tenant {tenant? : Tenant ID to destroy (defaults to all smoke_*)}';

    protected $description = 'Destroy a disposable smoke-test tenant (local only)';

    public function handle(): int
    {
        if (app()->environment('production')) {
            $this->error('This command is for local development only. Aborting.');

            return self::FAILURE;
        }

        $tenantId = $this->argument('tenant');

        if ($tenantId && ! str_starts_with($tenantId, 'smoke_')) {
            $this->error('Only smoke_* tenants can be destroyed by this command.');

            return self::FAILURE;
        }

        $query = Tenant::query();
        if ($tenantId) {
            $query->where('id', $tenantId);
        } else {
            $query->where('id', 'like', 'smoke_%');
        }

        $tenants = $query->get();

        if ($tenants->isEmpty()) {
            $this->warn('No smoke tenants found.');

            return self::SUCCESS;
        }

        foreach ($tenants as $tenant) {
            $this->line("Destroying tenant [{$tenant->id}]...");
            try {
                $tenant->database()->manager()->deleteDatabase($tenant);
                $this->line('  Database dropped.');
            } catch (\Throwable $e) {
                $this->warn("  Could not drop DB: {$e->getMessage()}");
            }
            $tenant->delete();
            $this->info("  Tenant [{$tenant->id}] destroyed.");
        }

        return self::SUCCESS;
    }
}
