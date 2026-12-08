<?php

declare(strict_types=1);

namespace App\Services\Reporting;

use App\Models\DashboardWidget;
use App\Models\ReportDefinition;

/**
 * Resolves the category-driven report tree and dashboard for the shell.
 *
 * Universal (`*`) rows are the baseline; a category-specific row with the same
 * key overrides the universal one (rename/re-point without touching code). The
 * result is grouped into sections for the Reports Center.
 */
class ReportCatalog
{
    /**
     * @var array<string, string>
     */
    private const SECTION_LABELS = [
        'financial' => 'Financial',
        'inventory' => 'Inventory',
        'sales' => 'Sales',
        'purchase' => 'Purchase',
        'tax' => 'Tax',
        'hrm' => 'People',
        'vertical' => 'Vertical',
        'general' => 'General',
    ];

    /**
     * The report tree for a category, grouped into ordered sections.
     *
     * @return array<int, array{key: string, label: string, reports: array<int, array<string, mixed>>}>
     */
    public function tree(?string $categoryKey): array
    {
        $rows = $this->resolve($categoryKey);

        $bySection = [];
        foreach ($rows as $row) {
            $section = (string) ($row['section'] ?? 'general');
            $bySection[$section][] = [
                'key' => $row['key'],
                'label' => $row['label'],
                'component_name' => $row['component_name'],
                'icon' => $row['icon'],
                'permission' => $row['permission'],
            ];
        }

        // Preserve the catalog's sort order for sections (first appearance).
        $sections = [];
        foreach ($bySection as $section => $reports) {
            $sections[] = [
                'key' => $section,
                'label' => self::SECTION_LABELS[$section] ?? ucfirst($section),
                'reports' => $reports,
            ];
        }

        return $sections;
    }

    /**
     * Flat, ordered list of report nodes for a category.
     *
     * @return array<int, array<string, mixed>>
     */
    public function flat(?string $categoryKey): array
    {
        return array_values($this->resolve($categoryKey));
    }

    /**
     * Active dashboard widgets for a category.
     *
     * @return array<int, array<string, mixed>>
     */
    public function dashboards(?string $categoryKey): array
    {
        $rows = DashboardWidget::query()
            ->forCategory($categoryKey)
            ->orderBy('sort_order')
            ->orderBy('label')
            ->get();

        $resolved = [];
        foreach ($rows as $row) {
            $resolved[$row->key] = [
                'key' => $row->key,
                'label' => $row->label,
                'variant' => $row->variant,
                'size' => $row->size,
                'workspaces' => $row->workspaces ?? [],
                'category_key' => $row->category_key,
            ];
        }

        return array_values($resolved);
    }

    /**
     * Universal rows overlaid by category-specific rows (same key wins).
     *
     * @return array<string, array<string, mixed>>
     */
    private function resolve(?string $categoryKey): array
    {
        $rows = ReportDefinition::query()
            ->forCategory($categoryKey)
            ->orderBy('sort_order')
            ->orderBy('label')
            ->get();

        $resolved = [];
        foreach ($rows as $row) {
            // Universal first (ordered), then category rows override by key.
            $resolved[$row->key] = [
                'key' => $row->key,
                'label' => $row->label,
                'section' => $row->section,
                'component_name' => $row->component_name,
                'icon' => $row->icon,
                'permission' => $row->permission,
                'category_key' => $row->category_key,
            ];
        }

        return $resolved;
    }
}
