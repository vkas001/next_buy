<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Tenancy\CompanyDatabaseManager;
use Tests\TestCase;

/**
 * fiscal_years is company-tier reference data owned by the masters module, but
 * kernel folders (13_nepal) and other module company migrations declare foreign
 * keys to it. The resolved company migration order must therefore place the
 * masters path immediately after 01_company (and only once).
 */
class CompanyMigrationOrderTest extends TestCase
{
    public function test_masters_company_migrations_run_immediately_after_01_company(): void
    {
        $paths = app(CompanyDatabaseManager::class)->companyMigrationPaths();

        $anchor = array_search(database_path('migrations/tenant/01_company'), $paths, true);

        $this->assertNotFalse($anchor, '01_company must be in the company migration path list.');
        $this->assertArrayHasKey($anchor + 1, $paths);

        $marker = DIRECTORY_SEPARATOR.'masters'.DIRECTORY_SEPARATOR;

        $this->assertStringContainsString(
            $marker,
            $paths[$anchor + 1],
            'The masters company migration path must immediately follow 01_company.'
        );

        $mastersPaths = array_values(array_filter(
            $paths,
            fn (string $path): bool => str_contains($path, $marker)
        ));

        $this->assertCount(1, $mastersPaths, 'The masters company migration path must appear exactly once.');
    }
}
