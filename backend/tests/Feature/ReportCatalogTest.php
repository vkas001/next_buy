<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ReportDefinition;
use App\Services\Reporting\ReportCatalog;
use Database\Seeders\DashboardWidgetSeeder;
use Database\Seeders\ReportDefinitionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

/**
 * D14 — category-driven report tree + dashboard catalog.
 */
class ReportCatalogTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ReportDefinitionSeeder::class);
        $this->seed(DashboardWidgetSeeder::class);
    }

    public function test_universal_tree_is_available_without_a_category(): void
    {
        $sections = app(ReportCatalog::class)->tree(null);

        $keys = collect($sections)->flatMap(fn (array $s) => array_column($s['reports'], 'key'))->all();

        $this->assertContains('trial_balance', $keys);
        $this->assertContains('vat_summary', $keys);

        $financial = collect($sections)->firstWhere('key', 'financial');
        $this->assertSame('Financial', $financial['label']);
    }

    public function test_category_tree_adds_vertical_reports(): void
    {
        $flat = app(ReportCatalog::class)->flat('hospital');
        $keys = array_column($flat, 'key');

        // Universal report still present.
        $this->assertContains('trial_balance', $keys);
        // Hospital-specific reports added.
        $this->assertContains('opd_register', $keys);
        $this->assertContains('lab_register', $keys);

        // A category without extras sees only the universal set.
        $retailKeys = array_column(app(ReportCatalog::class)->flat('retail'), 'key');
        $this->assertNotContains('opd_register', $retailKeys);
    }

    public function test_a_category_row_overrides_the_universal_report(): void
    {
        ReportDefinition::create([
            'category_key' => 'school',
            'key' => 'sales_register',
            'label' => 'Fee Collection Register',
            'section' => 'financial',
            'component_name' => 'TenantReportsSalesRegister',
            'permission' => 'reports:view',
            'sort_order' => 100,
            'is_active' => true,
        ]);

        $flat = collect(app(ReportCatalog::class)->flat('school'))->keyBy('key');

        $this->assertSame('Fee Collection Register', $flat['sales_register']['label']);
        // No duplicate entry — the override replaced the universal row.
        $this->assertSame(1, $flat->where('key', 'sales_register')->count());
    }

    public function test_dashboards_merge_universal_and_category_widgets(): void
    {
        $school = array_column(app(ReportCatalog::class)->dashboards('school'), 'key');

        $this->assertContains('sales_today', $school);   // universal
        $this->assertContains('fee_dues', $school);      // school-specific

        $retail = array_column(app(ReportCatalog::class)->dashboards('retail'), 'key');
        $this->assertContains('pos_live', $retail);
        $this->assertNotContains('fee_dues', $retail);
    }

    public function test_reports_routes_are_registered(): void
    {
        $this->assertNotEquals(404, $this->getJson('/api/company/reports/tree')->getStatusCode());
        $this->assertNotEquals(404, $this->getJson('/api/company/reports/dashboard')->getStatusCode());
    }
}
