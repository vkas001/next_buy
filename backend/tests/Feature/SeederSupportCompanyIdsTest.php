<?php

declare(strict_types=1);

namespace Tests\Feature;

use Database\Seeders\Tenant\Concerns\SeederSupport;
use Tests\TestCase;

/**
 * Company-tier databases do not carry a `companies` table (it lives in the
 * tenant DB), so `companyIds()` must fall back to the active company context.
 * Before this, seeders such as PurchaseTypeSeeder looped over nothing and
 * silently seeded no rows.
 */
class SeederSupportCompanyIdsTest extends TestCase
{
    public function test_falls_back_to_the_active_company_when_companies_table_is_missing(): void
    {
        config(['tenant.company_id' => 7]);

        $this->assertSame([7], $this->seeder()->ids());
    }

    public function test_returns_empty_when_no_company_context_is_active(): void
    {
        config(['tenant.company_id' => null]);

        $this->assertSame([], $this->seeder()->ids());
    }

    private function seeder(): object
    {
        return new class
        {
            use SeederSupport;

            /** Simulate a company DB with no `companies` table. */
            protected function hasTable(string $table): bool
            {
                return false;
            }

            /** @return list<int> */
            public function ids(): array
            {
                return $this->companyIds();
            }
        };
    }
}
