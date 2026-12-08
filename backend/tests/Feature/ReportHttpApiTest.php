<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TenantTestCase;

/**
 * Report endpoints are company-tier and must be authenticated (the provider
 * math is covered by the service-level report tests).
 */
class ReportHttpApiTest extends TenantTestCase
{
    public function test_report_endpoints_require_authentication(): void
    {
        $headers = ['X-Tenant-ID' => $this->tenant->id];

        $this->withHeaders($headers)->getJson('/api/company/reports/trial-balance')->assertStatus(401);
        $this->withHeaders($headers)->getJson('/api/company/reports/ledger')->assertStatus(401);
        $this->withHeaders($headers)->getJson('/api/company/reports/day-book')->assertStatus(401);
        $this->withHeaders($headers)->getJson('/api/company/reports/tree')->assertStatus(401);
    }
}
