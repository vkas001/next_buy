<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\Tenant;
use App\Services\Tenancy\CompanyContextResolver;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Ibiz\Modules\Masters\Services\DocumentNumberService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Fiscal-year rollover for document numbering (run on/just before Shrawan 1).
 *
 * Clones every active sequence into the incoming fiscal year starting at 1 and
 * locks the outgoing year's rows so they can no longer be allocated (reprints
 * still resolve them). Without --from/--to it uses the company's current fiscal
 * year and the next one by start date.
 */
class NumberingRollover extends Command
{
    protected $signature = 'numbering:rollover
                            {--tenant= : Only roll over a specific tenant ID}
                            {--company= : Only roll over a specific company ID}
                            {--from= : Outgoing fiscal year ID (defaults to the current one)}
                            {--to= : Incoming fiscal year ID (defaults to the next by start date)}';

    protected $description = 'Roll document number sequences over to the next fiscal year';

    public function handle(): int
    {
        $tenants = $this->option('tenant')
            ? Tenant::where('id', $this->option('tenant'))->get()
            : Tenant::all();

        if ($tenants->isEmpty()) {
            $this->warn('No tenants found.');

            return self::SUCCESS;
        }

        $rolled = 0;
        $failed = 0;

        foreach ($tenants as $tenant) {
            tenancy()->initialize($tenant);
            $this->line("Tenant: {$tenant->id}");

            $companies = $this->option('company')
                ? Company::where('id', $this->option('company'))->get()
                : Company::all();

            foreach ($companies as $company) {
                app(CompanyContextResolver::class)->resolve($company->id);

                try {
                    if (! Schema::connection('company')->hasTable('document_number_sequences')) {
                        $this->warn("  [{$company->id}] {$company->name}: document_number_sequences table missing.");
                        $failed++;

                        continue;
                    }

                    $from = $this->option('from')
                        ? (int) $this->option('from')
                        : (int) FiscalYear::query()->where('is_current', true)->value('id');

                    $to = $this->option('to')
                        ? (int) $this->option('to')
                        : (int) FiscalYear::query()
                            ->where('start_date', '>', FiscalYear::query()->whereKey($from)->value('end_date'))
                            ->orderBy('start_date')
                            ->value('id');

                    if ($from === 0 || $to === 0 || $from === $to) {
                        $this->warn("  [{$company->id}] {$company->name}: could not resolve from/to fiscal years (from={$from}, to={$to}).");
                        $failed++;

                        continue;
                    }

                    $result = app(DocumentNumberService::class)->rolloverFiscalYear($from, $to);

                    $this->info("  [{$company->id}] {$company->name}: {$result['created']} created, {$result['locked']} locked (FY {$from} -> {$to}).");
                    $rolled++;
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
        $this->info("Done. {$rolled} rolled over, {$failed} failed.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
