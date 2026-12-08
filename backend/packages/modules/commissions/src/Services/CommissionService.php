<?php

declare(strict_types=1);

namespace Ibiz\Modules\Commissions\Services;

use Ibiz\Modules\Commissions\Models\CommissionEntry;
use Ibiz\Modules\Commissions\Models\CommissionRule;
use Ibiz\Modules\Sales\Models\SalesDocument;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Commission rule engine + read-only projection.
 *
 * Rules are matched against a posted sale in specificity order
 * (employee > role > item category > global), then by `priority`, then by the
 * most recent `effective_from`. Exactly one rule applies to a document. Money
 * is integer minor units throughout; a percentage commission uses basis points
 * (`rate_bps`, 500 = 5.00%) and half-up integer rounding, so no float ever
 * touches a monetary value.
 *
 * The projection is idempotent per sales document (unique `sales_document_id`),
 * so repeated saves of a posted sale or a backfill never double-count. There is
 * no ledger effect here: commissions are a review/reporting projection, not a
 * money movement. A payout would post through the shared `PostTransaction`
 * kernel (deferred until a commission-expense chart account exists).
 */
final class CommissionService
{
    private const SPECIFICITY_EMPLOYEE = 3;

    private const SPECIFICITY_ROLE = 2;

    private const SPECIFICITY_ITEM_GROUP = 1;

    private const SPECIFICITY_GLOBAL = 0;

    /**
     * Project a commission entry for a posted sales document. Returns the
     * existing entry when one already exists (idempotent), or null when the
     * document is not posted, has no seller, or matches no active rule.
     */
    public function projectForSale(SalesDocument $document): ?CommissionEntry
    {
        if ((string) $document->document_status !== 'posted') {
            return null;
        }

        $documentId = (int) $document->id;

        if ($documentId <= 0) {
            return null;
        }

        if (! $this->hasTable('commission_entries')) {
            return null;
        }

        return DB::connection('company')->transaction(function () use ($document, $documentId): ?CommissionEntry {
            $existing = CommissionEntry::query()->where('sales_document_id', $documentId)->first();

            if ($existing !== null) {
                return $existing;
            }

            $employeeId = (int) ($document->created_by_user_id ?? 0);

            if ($employeeId <= 0) {
                return null;
            }

            $on = $document->document_date ? Carbon::parse((string) $document->document_date) : now();

            $rule = $this->resolveRule(
                $employeeId,
                $this->sellerRoleIds($employeeId),
                $this->documentItemGroupIds($documentId),
                $on,
            );

            if ($rule === null) {
                return null;
            }

            $base = $rule->item_group_id !== null
                ? $this->groupBaseMinor($documentId, (int) $rule->item_group_id)
                : (int) ($document->total_amount ?? 0);

            return CommissionEntry::query()->create([
                'sales_document_id' => $documentId,
                'employee_id' => $employeeId,
                'commission_rule_id' => (int) $rule->id,
                'commission_type' => (string) $rule->commission_type,
                'rate_bps' => (int) $rule->rate_bps,
                'flat_minor' => (int) $rule->flat_minor,
                'base_amount_minor' => $base,
                'commission_minor' => $this->computeCommission($rule, $base),
                'document_date' => $on->toDateString(),
            ]);
        });
    }

    /**
     * Pick the single most specific active rule that matches the seller and the
     * document's categories on the given date.
     *
     * @param  array<int, int>  $roleIds
     * @param  array<int, int>  $itemGroupIds
     */
    public function resolveRule(int $employeeId, array $roleIds, array $itemGroupIds, Carbon $on): ?CommissionRule
    {
        $rules = CommissionRule::query()->effectiveOn($on)->get();

        $best = null;
        $bestScore = null;

        foreach ($rules as $rule) {
            if (! $this->ruleMatches($rule, $employeeId, $roleIds, $itemGroupIds)) {
                continue;
            }

            $score = [
                $this->specificity($rule),
                (int) $rule->priority,
                $rule->effective_from?->getTimestamp() ?? 0,
            ];

            if ($bestScore === null || $score > $bestScore) {
                $best = $rule;
                $bestScore = $score;
            }
        }

        return $best;
    }

    /**
     * Compute the commission (integer minor units) for a rule and a base.
     */
    public function computeCommission(CommissionRule $rule, int $baseMinor): int
    {
        if ($rule->commission_type === CommissionRule::TYPE_FLAT) {
            return max(0, (int) $rule->flat_minor);
        }

        $base = max(0, $baseMinor);
        $rateBps = max(0, (int) $rule->rate_bps);

        // Half-up: round(base * rateBps / 10000).
        return intdiv($base * $rateBps + 5000, 10000);
    }

    /**
     * Project commission entries for every posted sale in the (optional) date
     * range. Idempotent: documents that already have an entry are left as-is.
     * Returns the number of documents that have an entry after the run.
     */
    public function generate(?string $from = null, ?string $to = null): int
    {
        if (! $this->hasTable('sales_documents')) {
            return 0;
        }

        $ids = DB::connection('company')->table('sales_documents')
            ->where('document_status', 'posted')
            ->whereNull('deleted_at')
            ->when($from, fn ($q) => $q->whereDate('document_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('document_date', '<=', $to))
            ->pluck('id');

        $processed = 0;

        foreach ($ids as $id) {
            $document = SalesDocument::query()->find((int) $id);

            if ($document instanceof SalesDocument && $this->projectForSale($document) !== null) {
                $processed++;
            }
        }

        return $processed;
    }

    /**
     * Per-seller metrics: sales count, sales total, average basket and the
     * projected commission total (integer minor units), optionally date-ranged.
     *
     * @return array<int, array{employee_id: int, sales_count: int, sales_total_minor: int, average_basket_minor: int, commission_total_minor: int}>
     */
    public function sellerMetrics(?string $from = null, ?string $to = null): array
    {
        if (! $this->hasTable('sales_documents')) {
            return [];
        }

        $rows = DB::connection('company')->table('sales_documents')
            ->where('document_status', 'posted')
            ->whereNull('deleted_at')
            ->when($from, fn ($q) => $q->whereDate('document_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('document_date', '<=', $to))
            ->selectRaw('created_by_user_id as employee_id, COUNT(*) as sales_count, COALESCE(SUM(total_amount), 0) as sales_total_minor')
            ->groupBy('created_by_user_id')
            ->get();

        $commissions = collect();
        if ($this->hasTable('commission_entries')) {
            $commissions = DB::connection('company')->table('commission_entries')
                ->selectRaw('employee_id, COALESCE(SUM(commission_minor), 0) as commission_total_minor')
                ->groupBy('employee_id')
                ->pluck('commission_total_minor', 'employee_id');
        }

        return $rows->map(function ($row) use ($commissions): array {
            $count = (int) $row->sales_count;
            $total = (int) $row->sales_total_minor;

            return [
                'employee_id' => (int) $row->employee_id,
                'sales_count' => $count,
                'sales_total_minor' => $total,
                'average_basket_minor' => $count > 0 ? intdiv($total, $count) : 0,
                'commission_total_minor' => (int) ($commissions[(int) $row->employee_id] ?? 0),
            ];
        })->all();
    }

    /**
     * @param  array<int, int>  $roleIds
     * @param  array<int, int>  $itemGroupIds
     */
    private function ruleMatches(CommissionRule $rule, int $employeeId, array $roleIds, array $itemGroupIds): bool
    {
        if ($rule->employee_id !== null) {
            return (int) $rule->employee_id === $employeeId;
        }

        if ($rule->role_id !== null) {
            return in_array((int) $rule->role_id, $roleIds, true);
        }

        if ($rule->item_group_id !== null) {
            return in_array((int) $rule->item_group_id, $itemGroupIds, true);
        }

        return true;
    }

    private function specificity(CommissionRule $rule): int
    {
        if ($rule->employee_id !== null) {
            return self::SPECIFICITY_EMPLOYEE;
        }

        if ($rule->role_id !== null) {
            return self::SPECIFICITY_ROLE;
        }

        if ($rule->item_group_id !== null) {
            return self::SPECIFICITY_ITEM_GROUP;
        }

        return self::SPECIFICITY_GLOBAL;
    }

    /**
     * @return array<int, int>
     */
    private function sellerRoleIds(int $employeeId): array
    {
        if (! $this->hasTable('model_has_roles')) {
            return [];
        }

        return DB::connection('company')->table('model_has_roles')
            ->where('model_id', $employeeId)
            ->pluck('role_id')
            ->map(fn ($value): int => (int) $value)
            ->all();
    }

    /**
     * @return array<int, int>
     */
    private function documentItemGroupIds(int $documentId): array
    {
        if (! $this->hasTable('sales_document_items') || ! $this->hasTable('items')) {
            return [];
        }

        return DB::connection('company')->table('sales_document_items as lines')
            ->join('items', 'items.id', '=', 'lines.item_id')
            ->where('lines.sales_document_id', $documentId)
            ->whereNotNull('items.item_group_id')
            ->distinct()
            ->pluck('items.item_group_id')
            ->map(fn ($value): int => (int) $value)
            ->all();
    }

    /**
     * Commission base for an item-category rule: the net line value
     * (`unit_price * quantity - discount_amount`) of the matching category's
     * lines, in integer minor units.
     */
    private function groupBaseMinor(int $documentId, int $itemGroupId): int
    {
        if (! $this->hasTable('sales_document_items') || ! $this->hasTable('items')) {
            return 0;
        }

        return (int) DB::connection('company')->table('sales_document_items as lines')
            ->join('items', 'items.id', '=', 'lines.item_id')
            ->where('lines.sales_document_id', $documentId)
            ->where('items.item_group_id', $itemGroupId)
            ->sum(DB::raw('lines.unit_price * lines.quantity - lines.discount_amount'));
    }

    private function hasTable(string $table): bool
    {
        try {
            return Schema::connection('company')->hasTable($table);
        } catch (\Throwable) {
            return false;
        }
    }
}
