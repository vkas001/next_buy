<?php

declare(strict_types=1);

namespace Ibiz\Modules\Reports\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Services\Reporting\ReportCatalog;
use Ibiz\Modules\Reports\Services\BalanceSheetReport;
use Ibiz\Modules\Reports\Services\BatchExpiryReport;
use Ibiz\Modules\Reports\Services\CashBookReport;
use Ibiz\Modules\Reports\Services\CashFlowStatementReport;
use Ibiz\Modules\Reports\Services\DayBookReport;
use Ibiz\Modules\Reports\Services\DemandForecastReport;
use Ibiz\Modules\Reports\Services\InventoryTurnoverReport;
use Ibiz\Modules\Reports\Services\IrdStatutoryReports;
use Ibiz\Modules\Reports\Services\LedgerReport;
use Ibiz\Modules\Reports\Services\LowStockReport;
use Ibiz\Modules\Reports\Services\ProfitLossReport;
use Ibiz\Modules\Reports\Services\SalesRegisterReport;
use Ibiz\Modules\Reports\Services\StockLedgerReport;
use Ibiz\Modules\Reports\Services\StockSummaryReport;
use Ibiz\Modules\Reports\Services\StockValuationReport;
use Ibiz\Modules\Reports\Services\TrialBalanceReport;
use Ibiz\Modules\Reports\Services\VatSummaryReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The category-driven report tree + dashboard for the active company. The shell
 * renders the Reports Center and Home widgets entirely from these payloads, so a
 * vertical adds reports/widgets as catalog rows, not code.
 */
class ReportTreeController extends Controller
{
    public function __construct(private readonly ReportCatalog $catalog) {}

    public function tree(): JsonResponse
    {
        $category = $this->category();

        return response()->json([
            'success' => true,
            'data' => [
                'category' => $category,
                'sections' => $this->catalog->tree($category),
            ],
        ]);
    }

    public function dashboard(): JsonResponse
    {
        $category = $this->category();

        return response()->json([
            'success' => true,
            'data' => [
                'category' => $category,
                'widgets' => $this->catalog->dashboards($category),
            ],
        ]);
    }

    public function trialBalance(Request $request, TrialBalanceReport $report): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        return response()->json([
            'success' => true,
            'data' => $report->build($validated['from'] ?? null, $validated['to'] ?? null),
        ]);
    }

    public function stockSummary(Request $request, StockSummaryReport $report): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'include_zero' => ['nullable', 'boolean'],
        ]);

        return response()->json([
            'success' => true,
            'data' => $report->build(
                isset($validated['branch_id']) ? (int) $validated['branch_id'] : null,
                (bool) ($validated['include_zero'] ?? true),
            ),
        ]);
    }

    public function stockLedger(Request $request, StockLedgerReport $report): JsonResponse
    {
        $validated = $request->validate([
            'item_id' => ['required', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        return response()->json([
            'success' => true,
            'data' => $report->build(
                (int) $validated['item_id'],
                $validated['from'] ?? null,
                $validated['to'] ?? null,
            ),
        ]);
    }

    public function lowStock(Request $request, LowStockReport $report): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer'],
        ]);

        return response()->json([
            'success' => true,
            'data' => $report->build(
                isset($validated['branch_id']) ? (int) $validated['branch_id'] : null,
            ),
        ]);
    }

    public function salesRegister(Request $request, SalesRegisterReport $report): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        return response()->json([
            'success' => true,
            'data' => $report->build($validated['from'] ?? null, $validated['to'] ?? null),
        ]);
    }

    public function annexure13(Request $request, IrdStatutoryReports $report): JsonResponse
    {
        return $this->irdRegister($request, fn (?string $from, ?string $to): array => $report->annexure13($from, $to));
    }

    public function maskewari(Request $request, IrdStatutoryReports $report): JsonResponse
    {
        return $this->irdRegister($request, fn (?string $from, ?string $to): array => $report->maskewari($from, $to));
    }

    public function oneLakhAbove(Request $request, IrdStatutoryReports $report): JsonResponse
    {
        return $this->irdRegister($request, fn (?string $from, ?string $to): array => $report->oneLakhAbove($from, $to));
    }

    public function tdsRegister(Request $request, IrdStatutoryReports $report): JsonResponse
    {
        return $this->irdRegister($request, fn (?string $from, ?string $to): array => $report->tdsRegister($from, $to));
    }

    /**
     * @param  callable(?string, ?string): array<string, mixed>  $builder
     */
    private function irdRegister(Request $request, callable $builder): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        return response()->json([
            'success' => true,
            'data' => $builder($validated['from'] ?? null, $validated['to'] ?? null),
        ]);
    }

    public function stockValuation(Request $request, StockValuationReport $report): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'include_zero' => ['nullable', 'boolean'],
        ]);

        return response()->json([
            'success' => true,
            'data' => $report->build(
                isset($validated['branch_id']) ? (int) $validated['branch_id'] : null,
                (bool) ($validated['include_zero'] ?? false),
            ),
        ]);
    }

    public function batchExpiry(Request $request, BatchExpiryReport $report): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'within_days' => ['nullable', 'integer', 'min:0'],
            'include_depleted' => ['nullable', 'boolean'],
        ]);

        return response()->json([
            'success' => true,
            'data' => $report->build(
                isset($validated['branch_id']) ? (int) $validated['branch_id'] : null,
                isset($validated['within_days']) ? (int) $validated['within_days'] : null,
                (bool) ($validated['include_depleted'] ?? false),
            ),
        ]);
    }

    public function profitLoss(Request $request, ProfitLossReport $report): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        return response()->json([
            'success' => true,
            'data' => $report->build($validated['from'] ?? null, $validated['to'] ?? null),
        ]);
    }

    public function balanceSheet(Request $request, BalanceSheetReport $report): JsonResponse
    {
        $validated = $request->validate([
            'to' => ['nullable', 'date'],
        ]);

        return response()->json([
            'success' => true,
            'data' => $report->build($validated['to'] ?? null),
        ]);
    }

    public function vatSummary(Request $request, VatSummaryReport $report): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        return response()->json([
            'success' => true,
            'data' => $report->build($validated['from'] ?? null, $validated['to'] ?? null),
        ]);
    }

    public function ledger(Request $request, LedgerReport $report): JsonResponse
    {
        $validated = $request->validate([
            'company_account_id' => ['required', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        return response()->json([
            'success' => true,
            'data' => $report->build(
                (int) $validated['company_account_id'],
                $validated['from'] ?? null,
                $validated['to'] ?? null,
            ),
        ]);
    }

    public function dayBook(Request $request, DayBookReport $report): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        return response()->json([
            'success' => true,
            'data' => $report->build($validated['from'] ?? null, $validated['to'] ?? null),
        ]);
    }

    public function cashBook(Request $request, CashBookReport $report): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        return response()->json([
            'success' => true,
            'data' => $report->build($validated['from'] ?? null, $validated['to'] ?? null),
        ]);
    }

    public function cashFlow(Request $request, CashFlowStatementReport $report): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        return response()->json([
            'success' => true,
            'data' => $report->build($validated['from'] ?? null, $validated['to'] ?? null),
        ]);
    }

    public function inventoryTurnover(Request $request, InventoryTurnoverReport $report): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'class' => ['nullable', 'in:dead,slow,fast'],
            'dead_days' => ['nullable', 'integer', 'min:1'],
        ]);

        return response()->json([
            'success' => true,
            'data' => $report->build(
                isset($validated['branch_id']) ? (int) $validated['branch_id'] : null,
                $validated['from'] ?? null,
                $validated['to'] ?? null,
                $validated['class'] ?? null,
                (int) ($validated['dead_days'] ?? 90),
            ),
        ]);
    }

    public function demandForecast(Request $request, DemandForecastReport $report): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'lookback_days' => ['nullable', 'integer', 'min:1'],
            'lead_time_days' => ['nullable', 'integer', 'min:0'],
            'as_of' => ['nullable', 'date'],
        ]);

        return response()->json([
            'success' => true,
            'data' => $report->build(
                isset($validated['branch_id']) ? (int) $validated['branch_id'] : null,
                (int) ($validated['lookback_days'] ?? 90),
                (int) ($validated['lead_time_days'] ?? 7),
                $validated['as_of'] ?? null,
            ),
        ]);
    }

    private function category(): ?string
    {
        $companyId = (int) config('tenant.company_id');

        return $companyId ? Company::query()->find($companyId)?->category : null;
    }
}
