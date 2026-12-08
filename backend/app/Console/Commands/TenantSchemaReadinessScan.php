<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class TenantSchemaReadinessScan extends Command
{
    protected $signature = 'tenant:schema-readiness-scan
                            {--tenant= : Scan a single tenant by ID}
                            {--all-tenants : Scan all tenants}
                            {--format=json : Output format (json or markdown)}
                            {--output= : Output file path}';

    protected $description = 'Read-only scan tenant database for duplicate/orphan data that would block schema/index migrations.';

    private array $results = [];

    private int $passCount = 0;

    private int $warningCount = 0;

    private int $blockerCount = 0;

    private int $notVerifiedCount = 0;

    public function handle(): int
    {
        $this->warn('=== Tenant Schema Readiness Scan (READ-ONLY) ===');
        $this->warn('This command runs SELECT queries only. No data is modified.');
        $this->newLine();

        $tenants = $this->resolveTenants();

        if (empty($tenants)) {
            $this->error('No tenants found or specified. Use --tenant={id} or --all-tenants.');

            return 1;
        }

        foreach ($tenants as $tenantId) {
            $this->info("Scanning tenant: {$tenantId}");
            $this->scanTenant($tenantId);
        }

        $this->printSummary();
        $this->outputResults();

        return 0;
    }

    protected function resolveTenants(): array
    {
        if ($id = $this->option('tenant')) {
            return [$id];
        }

        if ($this->option('all-tenants')) {
            try {
                // Read-only: query central tenants table
                $rows = DB::connection('central')->table('tenants')
                    ->where('is_active', true)
                    ->pluck('id')
                    ->all();

                return $rows ?: [];
            } catch (\Throwable $e) {
                $this->warn("Cannot query central tenants table: {$e->getMessage()}");
                $this->warn('Falling back to central.tenants table...');
                try {
                    $rows = DB::table('tenants')
                        ->where('is_active', true)
                        ->pluck('id')
                        ->all();

                    return $rows ?: [];
                } catch (\Throwable $e2) {
                    $this->error("Cannot query tenants table: {$e2->getMessage()}");

                    return [];
                }
            }
        }

        return [];
    }

    protected function scanTenant(string $tenantId): void
    {
        try {
            $tenant = Tenant::find($tenantId);
            if (! $tenant) {
                $this->warn("  Tenant {$tenantId} not found, skipping.");

                return;
            }
            tenancy()->initialize($tenant);
        } catch (\Throwable $e) {
            $this->error("  Cannot initialize tenant {$tenantId}: {$e->getMessage()}");

            return;
        }

        $this->runCheck('duplicate_item_variant_sku', 'item_variants', function () {
            return $this->query('
                SELECT company_id, sku, COUNT(*) AS total
                FROM item_variants
                WHERE deleted_at IS NULL
                GROUP BY company_id, sku
                HAVING COUNT(*) > 1
            ');
        }, 'BLOCKER', 'U1', 'Merge or de-duplicate variant SKUs before adding unique constraint.');

        $this->runCheck('duplicate_item_unit_short_name', 'item_units', function () {
            return $this->query('
                SELECT item_id, short_name, COUNT(*) AS total
                FROM item_units
                GROUP BY item_id, short_name
                HAVING COUNT(*) > 1
            ');
        }, 'BLOCKER', 'U2', 'Merge or de-duplicate unit short_names before adding unique constraint.');

        $this->runCheck('multiple_main_units', 'item_units', function () {
            return $this->query('
                SELECT item_id, COUNT(*) AS main_units
                FROM item_units
                WHERE is_main = 1
                GROUP BY item_id
                HAVING COUNT(*) > 1
            ');
        }, 'BLOCKER', 'U3', 'Ensure only one unit per item has is_main = 1.');

        $this->runCheck('multiple_default_variants', 'item_variants', function () {
            return $this->query('
                SELECT item_id, COUNT(*) AS default_variants
                FROM item_variants
                WHERE is_default = 1 AND deleted_at IS NULL
                GROUP BY item_id
                HAVING COUNT(*) > 1
            ');
        }, 'WARNING', 'U4', 'Ensure only one variant per item has is_default = 1.');

        $this->runCheck('duplicate_item_prices', 'item_prices', function () {
            return $this->query('
                SELECT
                  item_id,
                  COALESCE(item_variant_id, 0) AS variant_key,
                  item_unit_id,
                  price_tier_id,
                  COALESCE(price_list_id, 0) AS price_list_key,
                  min_quantity,
                  COUNT(*) AS total
                FROM item_prices
                WHERE deleted_at IS NULL
                GROUP BY
                  item_id,
                  COALESCE(item_variant_id, 0),
                  item_unit_id,
                  price_tier_id,
                  COALESCE(price_list_id, 0),
                  min_quantity
                HAVING COUNT(*) > 1
            ');
        }, 'BLOCKER', 'U5', 'Remove duplicate price rows before adding unique constraint.');

        $this->runCheck('duplicate_opening_stocks', 'opening_stocks', function () {
            return $this->query("
                SELECT
                  company_id,
                  branch_id,
                  fiscal_year_id,
                  item_id,
                  COALESCE(item_variant_id, 0) AS variant_key,
                  item_unit_id,
                  COALESCE(batch_number, '') AS batch_key,
                  COUNT(*) AS total
                FROM opening_stocks
                GROUP BY
                  company_id,
                  branch_id,
                  fiscal_year_id,
                  item_id,
                  COALESCE(item_variant_id, 0),
                  item_unit_id,
                  COALESCE(batch_number, '')
                HAVING COUNT(*) > 1
            ");
        }, 'BLOCKER', 'U6', 'Remove duplicate opening stock records before adding unique constraint.');

        $this->runCheck('duplicate_stock_masters', 'stock_masters', function () {
            return $this->query('
                SELECT
                  company_id,
                  branch_id,
                  item_id,
                  COALESCE(item_variant_id, 0) AS variant_key,
                  COALESCE(item_unit_id, 0) AS unit_key,
                  COUNT(*) AS total
                FROM stock_masters
                GROUP BY
                  company_id,
                  branch_id,
                  item_id,
                  COALESCE(item_variant_id, 0),
                  COALESCE(item_unit_id, 0)
                HAVING COUNT(*) > 1
            ');
        }, 'BLOCKER', 'U7', 'Merge duplicate stock master rows before adding unique constraint.');

        $this->runCheck('duplicate_voucher_numbers', 'vouchers', function () {
            return $this->query('
                SELECT company_id, branch_id, fiscal_year_id, voucher_no, COUNT(*) AS total
                FROM vouchers
                WHERE cancelled_at IS NULL
                GROUP BY company_id, branch_id, fiscal_year_id, voucher_no
                HAVING COUNT(*) > 1
            ');
        }, 'BLOCKER', 'U8', 'Review duplicate voucher numbers and renumber if needed.');

        $this->runCheck('duplicate_sales_document_numbers', 'sales_documents', function () {
            return $this->query("
                SELECT company_id, branch_id, fiscal_year_id, document_number, COUNT(*) AS total
                FROM sales_documents
                WHERE document_status != 'cancelled'
                GROUP BY company_id, branch_id, fiscal_year_id, document_number
                HAVING COUNT(*) > 1
            ");
        }, 'BLOCKER', 'U9', 'Review duplicate sales document numbers.');

        $this->runCheck('duplicate_document_number_sequences', 'document_number_sequences', function () {
            return $this->query('
                SELECT
                  numbering_type_id,
                  COALESCE(branch_id, 0) AS branch_key,
                  COALESCE(terminal_id, 0) AS terminal_key,
                  COALESCE(fiscal_year_id, 0) AS fy_key,
                  series,
                  COUNT(*) AS total
                FROM document_number_sequences
                GROUP BY
                  numbering_type_id,
                  COALESCE(branch_id, 0),
                  COALESCE(terminal_id, 0),
                  COALESCE(fiscal_year_id, 0),
                  series
                HAVING COUNT(*) > 1
            ');
        }, 'WARNING', 'U10', 'Review duplicate document number sequences.');

        $this->runCheck('duplicate_account_balances', 'account_balances', function () {
            return $this->query('
                SELECT
                  company_account_id,
                  fiscal_year_id,
                  COALESCE(branch_id, 0) AS branch_key,
                  COUNT(*) AS total
                FROM account_balances
                GROUP BY
                  company_account_id,
                  fiscal_year_id,
                  COALESCE(branch_id, 0)
                HAVING COUNT(*) > 1
            ');
        }, 'WARNING', 'U11', 'Review duplicate account balance rows.');

        // Orphan fiscal year references
        $this->runCheck('orphan_voucher_fiscal_year', 'vouchers', function () {
            return $this->query('
                SELECT v.id AS voucher_id, v.fiscal_year_id
                FROM vouchers v
                LEFT JOIN fiscal_years fy ON fy.id = v.fiscal_year_id
                WHERE v.fiscal_year_id IS NOT NULL AND fy.id IS NULL
                LIMIT 100
            ');
        }, 'BLOCKER', 'FK1', 'Fix orphan fiscal_year references in vouchers before adding FK.');

        $this->runCheck('orphan_sales_document_fiscal_year', 'sales_documents', function () {
            return $this->query('
                SELECT sd.id AS sales_document_id, sd.fiscal_year_id
                FROM sales_documents sd
                LEFT JOIN fiscal_years fy ON fy.id = sd.fiscal_year_id
                WHERE sd.fiscal_year_id IS NOT NULL AND fy.id IS NULL
                LIMIT 100
            ');
        }, 'BLOCKER', 'FK2', 'Fix orphan fiscal_year references in sales_documents before adding FK.');

        $this->runCheck('orphan_stock_transaction_fiscal_year', 'stock_transactions', function () {
            return $this->query('
                SELECT st.id AS transaction_id, st.fiscal_year_id
                FROM stock_transactions st
                LEFT JOIN fiscal_years fy ON fy.id = st.fiscal_year_id
                WHERE st.fiscal_year_id IS NOT NULL AND fy.id IS NULL
                LIMIT 100
            ');
        }, 'BLOCKER', 'FK3', 'Fix orphan fiscal_year references in stock_transactions before adding FK.');

        // Orphan item references
        $this->runCheck('orphan_item_price_item', 'item_prices', function () {
            return $this->query('
                SELECT ip.id AS price_id, ip.item_id
                FROM item_prices ip
                LEFT JOIN items i ON i.id = ip.item_id
                WHERE ip.deleted_at IS NULL AND i.id IS NULL
                LIMIT 100
            ');
        }, 'WARNING', 'FK4', 'Remove or reassign orphan item_price records.');

        $this->runCheck('orphan_item_price_variant', 'item_prices', function () {
            return $this->query('
                SELECT ip.id AS price_id, ip.item_variant_id
                FROM item_prices ip
                LEFT JOIN item_variants iv ON iv.id = ip.item_variant_id
                WHERE ip.deleted_at IS NULL AND ip.item_variant_id IS NOT NULL AND iv.id IS NULL
                LIMIT 100
            ');
        }, 'WARNING', 'FK5', 'Remove or reassign orphan item_price variant references.');

        $this->runCheck('orphan_stock_master_item', 'stock_masters', function () {
            return $this->query('
                SELECT sm.id AS master_id, sm.item_id
                FROM stock_masters sm
                LEFT JOIN items i ON i.id = sm.item_id
                WHERE i.id IS NULL
                LIMIT 100
            ');
        }, 'WARNING', 'FK6', 'Remove orphan stock master records.');

        $this->runCheck('orphan_opening_stock_item', 'opening_stocks', function () {
            return $this->query('
                SELECT os.id AS os_id, os.item_id
                FROM opening_stocks os
                LEFT JOIN items i ON i.id = os.item_id
                WHERE i.id IS NULL
                LIMIT 100
            ');
        }, 'WARNING', 'FK7', 'Remove orphan opening stock records.');

        tenancy()->end();
    }

    protected function runCheck(string $code, string $table, callable $queryFn, string $defaultSeverity, string $blocks, string $recommendation): void
    {
        if (! Schema::hasTable($table)) {
            $this->notVerifiedCount++;
            $this->results[] = [
                'code' => $code,
                'table' => $table,
                'severity' => 'NOT VERIFIED',
                'rows_found' => null,
                'table_exists' => false,
                'blocks' => $blocks,
                'recommended_action' => 'Table does not exist. Verify migration order or schema.',
            ];

            return;
        }

        try {
            $rows = $queryFn();
            $count = is_array($rows) ? count($rows) : 0;

            $severity = $count > 0 ? $defaultSeverity : 'PASS';

            if ($severity === 'PASS') {
                $this->passCount++;
            } elseif ($severity === 'WARNING') {
                $this->warningCount++;
            } else {
                $this->blockerCount++;
            }

            $this->results[] = [
                'code' => $code,
                'table' => $table,
                'severity' => $severity,
                'rows_found' => $count,
                'table_exists' => true,
                'blocks' => $count > 0 ? $blocks : null,
                'recommended_action' => $count > 0 ? $recommendation : 'No issues found.',
                'sample_rows' => $count > 0 ? array_slice($rows, 0, 5) : [],
            ];
        } catch (\Throwable $e) {
            $this->notVerifiedCount++;
            $this->results[] = [
                'code' => $code,
                'table' => $table,
                'severity' => 'NOT VERIFIED',
                'rows_found' => null,
                'table_exists' => true,
                'error' => $e->getMessage(),
                'blocks' => $blocks,
                'recommended_action' => 'Query failed. Verify column names and schema.',
            ];
        }
    }

    protected function query(string $sql): array
    {
        try {
            return json_decode(json_encode(DB::select($sql)), true);
        } catch (\Throwable $e) {
            throw $e;
        }
    }

    protected function printSummary(): void
    {
        $this->newLine();
        $this->warn('=== SCAN SUMMARY ===');
        $this->line("  PASS:          {$this->passCount}");
        $this->line("  WARNING:       {$this->warningCount}");
        $this->line("  BLOCKER:       {$this->blockerCount}");
        $this->line("  NOT VERIFIED:  {$this->notVerifiedCount}");
        $this->line('  TOTAL CHECKS:  '.count($this->results));
    }

    protected function outputResults(): void
    {
        $format = $this->option('format');

        if ($format === 'markdown') {
            $this->outputMarkdown();

            return;
        }

        $outputPath = $this->option('output');
        if ($outputPath) {
            $dir = dirname($outputPath);
            if (! is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            file_put_contents($outputPath, $this->buildJson());
            $this->info("Report written to: {$outputPath}");
        } else {
            echo $this->buildJson()."\n";
        }
    }

    protected function buildJson(): string
    {
        $data = [
            'generated_at' => now()->toIso8601String(),
            'environment' => app()->environment(),
            'summary' => [
                'pass' => $this->passCount,
                'warning' => $this->warningCount,
                'blocker' => $this->blockerCount,
                'not_verified' => $this->notVerifiedCount,
                'total' => count($this->results),
            ],
            'checks' => $this->results,
        ];

        return json_encode($data, JSON_PRETTY_PRINT);
    }

    protected function outputMarkdown(): void
    {
        $lines = [];
        $lines[] = '# Tenant Schema Readiness Scan';
        $lines[] = '';
        $lines[] = 'Generated at: '.now()->toIso8601String();
        $lines[] = 'Environment: '.app()->environment();
        $lines[] = '';
        $lines[] = '## Summary';
        $lines[] = '';
        $lines[] = '| Status | Count |';
        $lines[] = '|--------|-------|';
        $lines[] = "| PASS | {$this->passCount} |";
        $lines[] = "| WARNING | {$this->warningCount} |";
        $lines[] = "| BLOCKER | {$this->blockerCount} |";
        $lines[] = "| NOT VERIFIED | {$this->notVerifiedCount} |";
        $lines[] = '';
        $lines[] = '## Checks';
        $lines[] = '';
        $lines[] = '| Code | Table | Severity | Rows | Blocks |';
        $lines[] = '|------|-------|----------|------|--------|';

        foreach ($this->results as $r) {
            $rows = $r['rows_found'] ?? 'N/A';
            $blocks = $r['blocks'] ?? 'N/A';
            $lines[] = "| {$r['code']} | {$r['table']} | {$r['severity']} | {$rows} | {$blocks} |";
        }

        echo implode("\n", $lines)."\n";
    }
}
