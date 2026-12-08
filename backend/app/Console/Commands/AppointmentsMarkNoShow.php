<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\Tenant;
use App\Services\Tenancy\CompanyContextResolver;
use Ibiz\Modules\Appointments\Services\AppointmentService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Mark scheduled/confirmed appointments whose date has passed as `no_show`.
 *
 * Iterates every tenant/company (a company-tier table), so it is safe to run
 * from the scheduler without an active company context. No-show is derived —
 * never hand-flipped.
 */
class AppointmentsMarkNoShow extends Command
{
    protected $signature = 'appointments:mark-no-show
                            {--tenant= : Only sweep a specific tenant ID}
                            {--company= : Only sweep a specific company ID}
                            {--date= : Sweep appointments dated before this date (default: today)}';

    protected $description = 'Mark past scheduled/confirmed appointments as no_show';

    public function handle(AppointmentService $service): int
    {
        $before = $this->option('date') ?: now()->toDateString();

        $tenants = $this->option('tenant')
            ? Tenant::query()->where('id', $this->option('tenant'))->get()
            : Tenant::query()->get();

        if ($tenants->isEmpty()) {
            $this->warn('No tenants found.');

            return self::SUCCESS;
        }

        $total = 0;
        $failed = 0;

        foreach ($tenants as $tenant) {
            tenancy()->initialize($tenant);

            $companies = $this->option('company')
                ? Company::query()->where('id', $this->option('company'))->get()
                : Company::query()->get();

            foreach ($companies as $company) {
                app(CompanyContextResolver::class)->resolve($company->id);

                try {
                    if (! Schema::connection('company')->hasTable('appt_appointments')) {
                        continue;
                    }

                    $count = $service->markNoShows($before);
                    $total += $count;

                    if ($count > 0) {
                        $this->info("  [{$company->id}] {$company->name}: {$count} marked no_show.");
                    }
                } catch (\Throwable $e) {
                    $this->error("  [{$company->id}] {$company->name}: FAILED - {$e->getMessage()}");
                    $failed++;
                } finally {
                    app(CompanyContextResolver::class)->clear();
                }
            }

            tenancy()->end();
        }

        $this->newLine();
        $this->info("Done. {$total} appointments marked no_show".($failed > 0 ? ", {$failed} companies failed." : '.'));

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
