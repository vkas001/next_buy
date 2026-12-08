<?php

declare(strict_types=1);

namespace Tests\Feature;

use Ibiz\Modules\Reports\Services\ReportProviderRegistry;
use Tests\TenantTestCase;

/**
 * Report render pipeline: the registry maps keys to providers and the render
 * endpoint returns HTML built from the same provider data.
 */
class ReportRenderTest extends TenantTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
    }

    public function test_registry_maps_every_report_key_to_a_provider(): void
    {
        $registry = app(ReportProviderRegistry::class);

        foreach ([
            'trial-balance', 'ledger', 'day-book', 'cash-book',
            'profit-loss', 'balance-sheet', 'vat-summary',
            'stock-summary', 'stock-ledger', 'low-stock', 'sales-register',
        ] as $key) {
            $this->assertTrue($registry->has($key), "Report key [{$key}] is not registered.");
        }
    }

    public function test_unknown_report_key_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        app(ReportProviderRegistry::class)->build('does-not-exist', []);
    }

    public function test_render_route_is_registered(): void
    {
        $this->assertNotEquals(
            404,
            $this->getJson('/api/company/reports/trial-balance/render')->getStatusCode(),
        );
    }
}
