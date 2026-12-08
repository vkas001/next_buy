<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\DashboardWidget;
use Illuminate\Database\Seeder;

/**
 * Seeds the central dashboard-widget catalog (universal `*` + per category).
 */
class DashboardWidgetSeeder extends Seeder
{
    /**
     * @var array<int, array<string, mixed>>
     */
    private const UNIVERSAL = [
        ['sales_today', 'Sales Today', 'sales-today', 'standard'],
        ['cash_position', 'Cash Position', 'cash-position', 'standard'],
        ['low_stock', 'Low Stock Alerts', 'low-stock', 'standard'],
        ['recent_vouchers', 'Recent Vouchers', 'recent-vouchers', 'wide'],
    ];

    /**
     * @var array<string, array<int, array<string, mixed>>>
     */
    private const CATEGORIES = [
        'hospital' => [
            ['opd_today', 'OPD Today', 'sales-today', 'standard'],
            ['pending_results', 'Pending Results', 'low-stock', 'standard'],
        ],
        'school' => [
            ['attendance_today', 'Attendance Today', 'team-roles', 'standard'],
            ['fee_dues', 'Fee Dues', 'ar-aging', 'wide'],
        ],
        'retail' => [
            ['pos_live', 'POS Live', 'pos-live', 'wide'],
        ],
        'cafe' => [
            ['pos_live', 'POS Live', 'pos-live', 'wide'],
        ],
        'bar' => [
            ['pos_live', 'POS Live', 'pos-live', 'wide'],
        ],
        'hospitality' => [
            ['occupancy_today', 'Occupancy Today', 'pos-live', 'wide'],
        ],
        'gaming_zone' => [
            ['slot_occupancy', 'Slot Occupancy', 'pos-live', 'wide'],
        ],
    ];

    public function run(): void
    {
        foreach (self::UNIVERSAL as $i => [$key, $label, $variant, $size]) {
            $this->upsert(DashboardWidget::UNIVERSAL, (string) $key, (string) $label, (string) $variant, (string) $size, $i);
        }

        foreach (self::CATEGORIES as $categoryKey => $widgets) {
            foreach ($widgets as $i => [$key, $label, $variant, $size]) {
                $this->upsert((string) $categoryKey, (string) $key, (string) $label, (string) $variant, (string) $size, 100 + $i);
            }
        }
    }

    private function upsert(string $categoryKey, string $key, string $label, string $variant, string $size, int $sort): void
    {
        DashboardWidget::updateOrCreate(
            ['category_key' => $categoryKey, 'key' => $key],
            [
                'label' => $label,
                'variant' => $variant,
                'size' => $size,
                'workspaces' => ['company'],
                'sort_order' => $sort,
                'is_active' => true,
            ],
        );
    }
}
