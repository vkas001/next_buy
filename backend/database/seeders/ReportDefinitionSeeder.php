<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\ReportDefinition;
use Illuminate\Database\Seeder;

/**
 * Seeds the central report-tree catalog.
 *
 * Universal (`*`) rows are the baseline every company sees; category rows add
 * the vertical's reports. A category row with the same `key` overrides the
 * universal label/route. Component names map to `@ibiz/reports` windows when one
 * exists; vertical reports may declare no component yet (future pages).
 */
class ReportDefinitionSeeder extends Seeder
{
    /**
     * Universal reports (finance/inventory/tax core).
     *
     * @var array<int, array<string, mixed>>
     */
    private const UNIVERSAL = [
        ['trial_balance', 'Trial Balance', 'financial', 'scale', 'TenantReportsTrialBalance'],
        ['ledger', 'Ledger', 'financial', 'book-open', 'TenantReportsLedger'],
        ['day_book', 'Day Book', 'financial', 'clock', 'TenantReportsDayBook'],
        ['cash_book', 'Cash Book', 'financial', 'banknote', 'TenantReportsCashBook'],
        ['profit_loss', 'Profit & Loss', 'financial', 'trending-up', 'TenantReportsProfitLoss'],
        ['balance_sheet', 'Balance Sheet', 'financial', 'scale', 'TenantReportsBalanceSheet'],
        ['stock_summary', 'Stock Summary', 'inventory', 'bar-chart-3', 'TenantReportsStockSummary'],
        ['stock_ledger', 'Stock Ledger', 'inventory', 'bar-chart', 'TenantReportsStockLedger'],
        ['low_stock', 'Low Stock', 'inventory', 'alert-triangle', 'TenantReportsLowStock'],
        ['stock_valuation', 'Stock Valuation', 'inventory', 'calculator', 'TenantReportsStockValuation'],
        ['batch_expiry', 'Batch / Expiry', 'inventory', 'calendar-clock', 'TenantReportsBatchExpiry'],
        ['vat_summary', 'VAT Summary', 'tax', 'calculator', 'TenantReportsVatSummary'],
        ['sales_register', 'Sales Register', 'sales', 'list', 'TenantReportsSalesRegister'],
    ];

    /**
     * Category-specific reports. `null` component = page not built yet.
     *
     * @var array<string, array<int, array<int, string|null>>>
     */
    private const CATEGORIES = [
        'hospital' => [
            ['opd_register', 'OPD Register', 'vertical', 'clipboard-list', null],
            ['lab_register', 'Lab Register', 'vertical', 'flask-conical', null],
            ['doctor_commission', 'Doctor Commission', 'vertical', 'stethoscope', null],
        ],
        'school' => [
            ['fee_collection', 'Fee Collection', 'vertical', 'wallet', null],
            ['attendance_register', 'Attendance Register', 'vertical', 'calendar-check', null],
            ['exam_results', 'Exam Results', 'vertical', 'graduation-cap', null],
        ],
        'pharmacy' => [
            ['expiry_report', 'Expiry Report', 'vertical', 'calendar-x', null],
            ['drug_register', 'Drug / Narcotics Register', 'vertical', 'pill', null],
        ],
        'hospitality' => [
            ['occupancy_report', 'Occupancy Report', 'vertical', 'bed-double', null],
            ['folio_register', 'Folio Register', 'vertical', 'receipt', null],
        ],
        'bar' => [
            ['daily_sales_register', 'Daily Sales Register', 'vertical', 'beer', null],
            ['stock_variance', 'Stock Variance', 'vertical', 'scale', null],
        ],
        'cafe' => [
            ['daily_sales_register', 'Daily Sales Register', 'vertical', 'coffee', null],
        ],
        'gaming_zone' => [
            ['session_report', 'Session Report', 'vertical', 'gamepad-2', null],
        ],
        'logistics' => [
            ['dispatch_report', 'Dispatch Report', 'vertical', 'truck', null],
        ],
        'manufacturing' => [
            ['production_report', 'Production Report', 'vertical', 'factory', null],
        ],
        'factory' => [
            ['production_report', 'Production Report', 'vertical', 'factory', null],
        ],
    ];

    public function run(): void
    {
        foreach (self::UNIVERSAL as $i => [$key, $label, $section, $icon, $component]) {
            $this->upsert(ReportDefinition::UNIVERSAL, (string) $key, (string) $label, (string) $section, $icon, $component, $i);
        }

        foreach (self::CATEGORIES as $categoryKey => $reports) {
            foreach ($reports as $i => [$key, $label, $section, $icon, $component]) {
                $this->upsert((string) $categoryKey, (string) $key, (string) $label, (string) $section, $icon, $component, 100 + $i);
            }
        }
    }

    private function upsert(string $categoryKey, string $key, string $label, string $section, ?string $icon, ?string $component, int $sort): void
    {
        ReportDefinition::updateOrCreate(
            ['category_key' => $categoryKey, 'key' => $key],
            [
                'label' => $label,
                'section' => $section,
                'icon' => $icon,
                'component_name' => $component,
                'permission' => 'reports:view',
                'sort_order' => $sort,
                'is_active' => true,
            ],
        );
    }
}
