<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hrm\Services;

use Ibiz\Modules\Hrm\Enums\EmploymentStatus;
use Ibiz\Modules\Hrm\Models\HrmCostCentre;
use Ibiz\Modules\Hrm\Models\HrmDepartment;
use Ibiz\Modules\Hrm\Models\HrmDesignation;
use Ibiz\Modules\Hrm\Models\HrmEmployee;
use Ibiz\Modules\Hrm\Models\HrmEmploymentType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only HR analytics (plan §16 H13): headcount, attrition/turnover,
 * absenteeism, payroll cost and recruitment-funnel aggregates.
 *
 * Everything is computed with bounded aggregate queries over tables that
 * already exist (no per-employee loops). Metrics whose source tables are not
 * shipped yet — attendance (H4), payroll (H7), recruitment (H9) — degrade to
 * `null` and are flagged in `sources`, so the endpoint is truthful before those
 * phases land and needs no change when they do.
 *
 * Money is signed integer minor units throughout (money policy); rates are
 * decimals.
 */
final class HrmAnalyticsService
{
    /**
     * @return array<string, mixed>
     */
    public function summary(string $from, string $to): array
    {
        return [
            'generated_at' => now()->toIso8601String(),
            'period' => ['from' => $from, 'to' => $to],
            'headcount' => $this->headcount(),
            'attrition' => $this->attrition($from, $to),
            'absenteeism' => $this->absenteeism($from, $to),
            'payroll_cost' => $this->payrollCost($from, $to),
            'recruitment_funnel' => $this->recruitmentFunnel(),
            'sources' => [
                'attendance' => Schema::connection('company')->hasTable('hrm_attendance_days'),
                'payroll' => Schema::connection('company')->hasTable('hrm_payroll_runs')
                    && Schema::connection('company')->hasTable('hrm_payroll_run_lines'),
                'recruitment' => Schema::connection('company')->hasTable('hrm_job_requisitions'),
            ],
        ];
    }

    /**
     * Current headcount: totals by lifecycle status plus grouped breakdowns.
     *
     * @return array<string, mixed>
     */
    private function headcount(): array
    {
        $counts = HrmEmployee::query()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $byStatus = [];
        foreach (EmploymentStatus::values() as $status) {
            $byStatus[$status] = (int) ($counts[$status] ?? 0);
        }

        return [
            'total' => (int) array_sum($byStatus),
            'by_status' => $byStatus,
            'by_department' => $this->group('department_id', HrmDepartment::class, 'name'),
            'by_designation' => $this->group('designation_id', HrmDesignation::class, 'title'),
            'by_employment_type' => $this->group('employment_type_id', HrmEmploymentType::class, 'name'),
            'by_cost_centre' => $this->group('cost_centre_id', HrmCostCentre::class, 'name'),
            'by_branch' => $this->group('primary_branch_id', null, 'name'),
        ];
    }

    /**
     * Turnover over [from, to]: joiners, exits, opening/closing/average
     * headcount and the turnover rate (exits / average headcount).
     *
     * @return array<string, mixed>
     */
    private function attrition(string $from, string $to): array
    {
        $joiners = HrmEmployee::query()->whereBetween('joined_on', [$from, $to])->count();

        $exits = HrmEmployee::query()->whereBetween('exited_on', [$from, $to])->count();

        $opening = HrmEmployee::query()
            ->whereDate('joined_on', '<', $from)
            ->where(function ($query) use ($from): void {
                $query->whereNull('exited_on')->orWhereDate('exited_on', '>=', $from);
            })
            ->count();

        $closing = HrmEmployee::query()
            ->whereDate('joined_on', '<=', $to)
            ->where(function ($query) use ($to): void {
                $query->whereNull('exited_on')->orWhereDate('exited_on', '>', $to);
            })
            ->count();

        $average = ($opening + $closing) / 2;

        return [
            'opening_headcount' => $opening,
            'closing_headcount' => $closing,
            'average_headcount' => round($average, 2),
            'joiners' => $joiners,
            'exits' => $exits,
            'turnover_rate' => $average > 0 ? round($exits / $average, 4) : 0.0,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function absenteeism(string $from, string $to): ?array
    {
        if (! Schema::connection('company')->hasTable('hrm_attendance_days')) {
            return null;
        }

        $days = DB::connection('company')
            ->table('hrm_attendance_days')
            ->whereBetween('work_date', [$from, $to]);

        $total = (clone $days)->count();
        $absent = (clone $days)->where('status', 'absent')->count();

        return [
            'total_days' => $total,
            'absent_days' => $absent,
            'absenteeism_rate' => $total > 0 ? round($absent / $total, 4) : 0.0,
        ];
    }

    /**
     * Payroll cost over runs whose period overlaps [from, to]. Amounts are
     * integer minor units.
     *
     * @return array<string, mixed>|null
     */
    private function payrollCost(string $from, string $to): ?array
    {
        $schema = Schema::connection('company');

        if (! $schema->hasTable('hrm_payroll_runs') || ! $schema->hasTable('hrm_payroll_run_lines')) {
            return null;
        }

        $totals = DB::connection('company')
            ->table('hrm_payroll_run_lines as line')
            ->join('hrm_payroll_runs as run', 'run.id', '=', 'line.run_id')
            ->whereDate('run.period_from', '<=', $to)
            ->where(function ($query) use ($from): void {
                $query->whereNull('run.period_to')->orWhereDate('run.period_to', '>=', $from);
            })
            ->selectRaw('COUNT(*) as line_count')
            ->selectRaw('COALESCE(SUM(line.gross_minor), 0) as gross_minor')
            ->selectRaw('COALESCE(SUM(line.deduction_minor), 0) as deduction_minor')
            ->selectRaw('COALESCE(SUM(line.net_minor), 0) as net_minor')
            ->first();

        return [
            'line_count' => (int) $totals->line_count,
            'gross_minor' => (int) $totals->gross_minor,
            'deduction_minor' => (int) $totals->deduction_minor,
            'net_minor' => (int) $totals->net_minor,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function recruitmentFunnel(): ?array
    {
        // Recruitment (ATS) is a deferred phase (plan §16 H9): no requisition or
        // applicant tables ship in v1, so the funnel is not computable. This
        // returns null until H9 adds the source tables.
        return null;
    }

    /**
     * Count employees grouped by a nullable FK column, resolving a display name
     * from its master table in a single lookup query.
     *
     * @param  class-string|null  $modelClass  master model, or null for the
     *                                         platform `branches` table
     * @return list<array{id: int|null, name: string, count: int}>
     */
    private function group(string $column, ?string $modelClass, string $labelColumn): array
    {
        $rows = HrmEmployee::query()
            ->selectRaw($column.' as bucket, COUNT(*) as aggregate')
            ->groupBy($column)
            ->get();

        $ids = $rows
            ->pluck('bucket')
            ->filter(fn ($value): bool => $value !== null)
            ->map(fn ($value): int => (int) $value)
            ->values()
            ->all();

        $labels = $this->labels($modelClass, $ids, $labelColumn);

        return $rows
            ->map(function ($row) use ($labels): array {
                $bucket = $row->bucket;

                return [
                    'id' => $bucket === null ? null : (int) $bucket,
                    'name' => $bucket === null
                        ? 'Unassigned'
                        : (string) ($labels[(int) $bucket] ?? 'Unknown'),
                    'count' => (int) $row->aggregate,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  class-string|null  $modelClass
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    private function labels(?string $modelClass, array $ids, string $labelColumn): array
    {
        if ($ids === []) {
            return [];
        }

        if ($modelClass !== null) {
            return $modelClass::query()->whereIn('id', $ids)->pluck($labelColumn, 'id')->all();
        }

        return DB::connection('company')
            ->table('branches')
            ->whereIn('id', $ids)
            ->pluck($labelColumn, 'id')
            ->all();
    }
}
