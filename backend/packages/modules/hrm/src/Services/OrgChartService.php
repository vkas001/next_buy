<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hrm\Services;

use Ibiz\Modules\Hrm\Models\HrmEmployee;
use Illuminate\Database\Eloquent\Collection;

/**
 * Builds the reporting-line organisation chart (plan §16 H13).
 *
 * The whole (filtered) employee set is loaded in one query and the tree is
 * assembled in memory, so the endpoint is bounded regardless of headcount
 * (no per-employee recursion into the database). Reporting-line cycles — which
 * a bad `reporting_manager_id` chain can create — are broken rather than
 * recursed into infinitely.
 */
final class OrgChartService
{
    /**
     * @param  array{root_id?: int|string|null, branch_id?: int|string|null, department_id?: int|string|null, status?: string|null}  $filters
     * @return array{roots: list<array<string, mixed>>, total: int}
     */
    public function tree(array $filters = []): array
    {
        $query = HrmEmployee::query()->with([
            'designation:id,title,code',
            'department:id,name,code',
            'costCentre:id,name,code',
        ]);

        if (! empty($filters['branch_id'])) {
            $query->where('primary_branch_id', (int) $filters['branch_id']);
        }

        if (! empty($filters['department_id'])) {
            $query->where('department_id', (int) $filters['department_id']);
        }

        if (! empty($filters['status'])) {
            $query->where('status', (string) $filters['status']);
        }

        /** @var Collection<int, HrmEmployee> $employees */
        $employees = $query->orderBy('first_name')->orderBy('last_name')->get();

        $nodes = [];
        $children = [];

        foreach ($employees as $employee) {
            $nodes[$employee->id] = $this->toNode($employee);
            $children[$employee->reporting_manager_id ?? 0][] = $employee->id;
        }

        $rootIds = [];

        foreach ($employees as $employee) {
            $managerId = $employee->reporting_manager_id;

            // A manager outside the filtered set makes its report a root, so a
            // filtered chart never silently drops the top of a line.
            if ($managerId === null || ! isset($nodes[$managerId])) {
                $rootIds[] = $employee->id;
            }
        }

        if (! empty($filters['root_id'])) {
            $rootId = (int) $filters['root_id'];
            $rootIds = isset($nodes[$rootId]) ? [$rootId] : [];
        } elseif ($rootIds === [] && $nodes !== []) {
            // Every employee sits inside a reporting-line cycle: surface one
            // node as the entry point so the chart is not silently empty.
            $rootIds = [array_key_first($nodes)];
        }

        $roots = [];

        foreach ($rootIds as $id) {
            $roots[] = $this->buildSubtree($id, $nodes, $children, []);
        }

        return ['roots' => $roots, 'total' => count($nodes)];
    }

    /**
     * @param  array<int, array<string, mixed>>  $nodes
     * @param  array<int, list<int>>  $children
     * @param  array<int, true>  $ancestors
     * @return array<string, mixed>
     */
    private function buildSubtree(int $id, array $nodes, array $children, array $ancestors): array
    {
        $node = $nodes[$id];
        $ancestors[$id] = true;
        $reports = [];

        foreach ($children[$id] ?? [] as $childId) {
            if (isset($ancestors[$childId])) {
                continue;
            }

            $reports[] = $this->buildSubtree($childId, $nodes, $children, $ancestors);
        }

        $node['direct_reports_count'] = count($reports);
        $node['reports'] = $reports;

        return $node;
    }

    /**
     * @return array<string, mixed>
     */
    private function toNode(HrmEmployee $employee): array
    {
        return [
            'id' => $employee->id,
            'employee_code' => $employee->employee_code,
            'full_name' => $employee->fullName(),
            'status' => $employee->status?->value,
            'designation_id' => $employee->designation_id,
            'department_id' => $employee->department_id,
            'cost_centre_id' => $employee->cost_centre_id,
            'reporting_manager_id' => $employee->reporting_manager_id,
            'designation' => $employee->designation ? [
                'id' => $employee->designation->id,
                'title' => $employee->designation->title,
                'code' => $employee->designation->code,
            ] : null,
            'department' => $employee->department ? [
                'id' => $employee->department->id,
                'name' => $employee->department->name,
                'code' => $employee->department->code,
            ] : null,
            'cost_centre' => $employee->costCentre ? [
                'id' => $employee->costCentre->id,
                'name' => $employee->costCentre->name,
                'code' => $employee->costCentre->code,
            ] : null,
            'direct_reports_count' => 0,
            'reports' => [],
        ];
    }
}
