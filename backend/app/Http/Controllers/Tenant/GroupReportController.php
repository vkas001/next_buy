<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Services\Reports\GroupConsolidationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Group consolidated reports (Owner Console) — tenant-scope endpoints that
 * fan out over every active company of the tenant. Access is gated by the
 * `group.reports.owner` middleware; these routes never require a company
 * context (ResolveTenantBusinessContext skips api/tenant/group/*).
 */
class GroupReportController extends Controller
{
    public function __construct(protected GroupConsolidationService $consolidation) {}

    /**
     * GET /api/tenant/group/trial-balance?as_of=YYYY-MM-DD
     */
    public function trialBalance(Request $request): JsonResponse
    {
        $params = $this->validateAsOf($request);

        return response()->json([
            'success' => true,
            'data' => $this->consolidation->trialBalance($params['as_of']),
        ]);
    }

    /**
     * GET /api/tenant/group/profit-loss?from=YYYY-MM-DD&to=YYYY-MM-DD
     */
    public function profitLoss(Request $request): JsonResponse
    {
        [$from, $to] = $this->validateRange($request);

        return response()->json([
            'success' => true,
            'data' => $this->consolidation->profitLoss($from, $to),
        ]);
    }

    /**
     * GET /api/tenant/group/balance-sheet?as_of=YYYY-MM-DD
     */
    public function balanceSheet(Request $request): JsonResponse
    {
        $params = $this->validateAsOf($request);

        return response()->json([
            'success' => true,
            'data' => $this->consolidation->balanceSheet($params['as_of']),
        ]);
    }

    /**
     * GET /api/tenant/group/kpis?from=YYYY-MM-DD&to=YYYY-MM-DD
     */
    public function kpis(Request $request): JsonResponse
    {
        [$from, $to] = $this->validateRange($request);

        return response()->json([
            'success' => true,
            'data' => $this->consolidation->kpis($from, $to),
        ]);
    }

    // -------------------------------------------------------------------------
    // Validation — generic messages only; details logged server-side.
    // -------------------------------------------------------------------------

    /**
     * @return array{as_of: string}
     */
    private function validateAsOf(Request $request): array
    {
        try {
            $validated = $request->validate([
                'as_of' => ['required', 'date', 'after_or_equal:2000-01-01', 'before_or_equal:today'],
            ]);
        } catch (ValidationException $exception) {
            $this->logInvalidParameters($request, $exception);

            throw ValidationException::withMessages([
                'params' => ['The report parameters are invalid.'],
            ]);
        }

        return ['as_of' => (string) $validated['as_of']];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function validateRange(Request $request): array
    {
        try {
            $validated = $request->validate([
                'from' => ['required', 'date', 'after_or_equal:2000-01-01'],
                'to' => ['required', 'date', 'after_or_equal:2000-01-01', 'before_or_equal:today', 'after_or_equal:from'],
            ]);
        } catch (ValidationException $exception) {
            $this->logInvalidParameters($request, $exception);

            throw ValidationException::withMessages([
                'params' => ['The report parameters are invalid.'],
            ]);
        }

        return [(string) $validated['from'], (string) $validated['to']];
    }

    private function logInvalidParameters(Request $request, ValidationException $exception): void
    {
        Log::info('Group report parameters rejected', [
            'url' => $request->fullUrl(),
            'errors' => $exception->errors(),
        ]);
    }
}
