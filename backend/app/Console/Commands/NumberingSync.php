<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\Tenant;
use App\Services\Tenancy\CompanyContextResolver;
use App\Services\Tenancy\CompanyDatabaseManager;
use Ibiz\Modules\Masters\Database\Seeders\NumberingTypeSeeder;
use Ibiz\Modules\Masters\Models\NumberingType;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sync the numbering type catalog (declared in each module's
 * payloads/numbering.yaml) into existing company databases, so a module added
 * after provisioning shows up in the Document Number Sequences UI without a
 * manual edit.
 */
class NumberingSync extends Command
{
    protected $signature = 'numbering:sync
                            {--tenant= : Only sync a specific tenant ID}
                            {--company= : Only sync a specific company ID}
                            {--provision : Run company migrations (delta) before syncing}
                            {--reset-sequences : Drop and re-record the numbering tables first (repair for company DBs built before the schema changed)}';

    protected $description = 'Sync the document numbering type catalog into company databases';

    public function handle(): int
    {
        $tenants = $this->option('tenant')
            ? Tenant::where('id', $this->option('tenant'))->get()
            : Tenant::all();

        if ($tenants->isEmpty()) {
            $this->warn('No tenants found.');

            return self::SUCCESS;
        }

        $synced = 0;
        $failed = 0;

        foreach ($tenants as $tenant) {
            tenancy()->initialize($tenant);
            $this->line("Tenant: {$tenant->id}");

            $companies = $this->option('company')
                ? Company::where('id', $this->option('company'))->get()
                : Company::all();

            foreach ($companies as $company) {
                if ($this->option('reset-sequences')) {
                    // Repair: a previously-applied migration that was edited in
                    // place will not re-run, so drop the tables and forget the
                    // migration rows to let the delta migrate rebuild them.
                    app(CompanyContextResolver::class)->resolve($company->id);
                    DB::connection('company')->statement('DROP TABLE IF EXISTS document_number_events');
                    DB::connection('company')->statement('DROP TABLE IF EXISTS document_number_sequences');
                    DB::connection('company')->table('migrations')->whereIn('migration', [
                        '2026_06_08_000001_create_document_number_sequences_table',
                        '2026_06_08_000002_create_document_number_events_table',
                    ])->delete();
                    app(CompanyContextResolver::class)->clear();
                }

                if ($this->option('provision')) {
                    // Delta-migrate the company database (idempotent repair for
                    // companies provisioned before a migration shipped).
                    app(CompanyDatabaseManager::class)->provision(
                        (int) $company->id,
                        (string) $tenant->id,
                        $company->name,
                    );
                }

                app(CompanyContextResolver::class)->resolve($company->id);

                try {
                    if (! Schema::connection('company')->hasTable('numbering_types')) {
                        $this->warn("  [{$company->id}] {$company->name}: numbering_types table missing (provision first).");
                        $failed++;

                        continue;
                    }

                    (new NumberingTypeSeeder)->run();
                    $count = NumberingType::query()->count();

                    $this->info("  [{$company->id}] {$company->name}: {$count} numbering types synced.");
                    $synced++;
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
        $this->info("Done. {$synced} synced, {$failed} failed.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
