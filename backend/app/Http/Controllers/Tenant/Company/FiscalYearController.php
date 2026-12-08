<?php

namespace App\Http\Controllers\Tenant\Company;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\Company\StoreFiscalYearRequest;
use App\Http\Requests\Tenant\Company\UpdateFiscalYearRequest;
use App\Http\Resources\FiscalYearResource;
use Ibiz\Modules\Masters\Models\FiscalYear;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Log;

class FiscalYearController extends Controller
{
    /**
     * List all fiscal years for a company.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = FiscalYear::query();

        if ($request->has('is_current')) {
            $query->where('is_current', $request->boolean('is_current'));
        }

        if ($request->has('is_closed')) {
            $query->where('is_closed', $request->boolean('is_closed'));
        }

        $fiscalYears = $query->orderBy('start_date', 'desc')->get();

        return FiscalYearResource::collection($fiscalYears);
    }

    /**
     * Store a new fiscal year.
     */
    public function store(StoreFiscalYearRequest $request): JsonResponse
    {
        try {
            $fiscalYear = FiscalYear::create($request->validated());

            return response()->json([
                'success' => true,
                'message' => 'Fiscal year created successfully',
                'data' => new FiscalYearResource($fiscalYear),
            ], 201);
        } catch (\Throwable $e) {
            Log::error('Failed to create fiscal year', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to create fiscal year: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Show a specific fiscal year.
     */
    public function show(string $id): FiscalYearResource
    {
        $fiscalYear = FiscalYear::findOrFail($id);

        return new FiscalYearResource($fiscalYear);
    }

    /**
     * Update a fiscal year.
     */
    public function update(UpdateFiscalYearRequest $request, string $id): JsonResponse
    {
        $fiscalYear = FiscalYear::findOrFail($id);

        try {
            $fiscalYear->update($request->validated());

            return response()->json([
                'success' => true,
                'message' => 'Fiscal year updated successfully',
                'data' => new FiscalYearResource($fiscalYear),
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to update fiscal year', ['fiscal_year_id' => $id, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update fiscal year: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Delete a fiscal year.
     */
    public function destroy(string $id): JsonResponse
    {
        $fiscalYear = FiscalYear::findOrFail($id);

        try {
            $fiscalYear->delete();

            return response()->json([
                'success' => true,
                'message' => 'Fiscal year deleted successfully',
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to delete fiscal year', ['fiscal_year_id' => $id, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to delete fiscal year: '.$e->getMessage(),
            ], 500);
        }
    }
}
