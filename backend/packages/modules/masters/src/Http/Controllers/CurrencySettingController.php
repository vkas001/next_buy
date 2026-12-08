<?php

declare(strict_types=1);

namespace Ibiz\Modules\Masters\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Masters\Http\Requests\UpsertCurrencySettingRequest;
use Ibiz\Modules\Masters\Http\Resources\CompanyCurrencySettingResource;
use Ibiz\Modules\Masters\Models\CashDenomination;
use Ibiz\Modules\Masters\Models\Currency;
use Ibiz\Modules\Masters\Services\CompanyCurrencySettingService;
use Ibiz\Modules\Masters\Services\CompanyMoneyPrecision;
use Ibiz\Modules\Masters\Support\CashDenominationBreakdown;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Log;

/**
 * Company currency settings (a singleton per company database).
 *
 * `index`/`show`/`store`/`update`/`destroy` are the masters-module CRUD
 * surface (api/company/masters/currency-settings); `upsert` is kept as the
 * legacy tenant-shell action (api/tenant/currency-settings/company/{id}).
 * All persistence lives in CompanyCurrencySettingService.
 */
class CurrencySettingController extends Controller
{
    public function __construct(
        protected CompanyCurrencySettingService $companyCurrencySettingService,
        protected CompanyMoneyPrecision $companyMoneyPrecision,
    ) {}

    public function index(): JsonResource
    {
        return CompanyCurrencySettingResource::collection(
            $this->companyCurrencySettingService->listing()
        );
    }

    /**
     * Return the active company's settings row (or a null payload when the
     * company has never configured currencies).
     */
    public function show(?string $companyId = null): JsonResponse|JsonResource
    {
        $setting = $this->companyCurrencySettingService->current();

        if (! $setting) {
            return response()->json(['data' => null]);
        }

        return new CompanyCurrencySettingResource($setting);
    }

    public function store(UpsertCurrencySettingRequest $request): JsonResponse
    {
        return $this->persist($request, null);
    }

    public function update(UpsertCurrencySettingRequest $request, string $id): JsonResponse
    {
        return $this->persist($request, (int) $id);
    }

    public function destroy(string $id): JsonResponse
    {
        try {
            $this->companyCurrencySettingService->delete((int) $id);

            return response()->json(['message' => 'Currency settings deleted successfully']);
        } catch (\Throwable $e) {
            Log::error('Failed to delete currency settings', ['id' => $id, 'error' => $e->getMessage()]);

            return response()->json(['message' => 'Currency settings could not be deleted.'], 500);
        }
    }

    /**
     * Cash-denomination breakdown for the active company's base currency (or an
     * explicit `base_currency_id`). Powers the Currency Settings preview and the
     * document template cash-count table. `amount` is an integer in the active
     * company's scaled units (R58/R59), and the default preview amount follows
     * the company's calculation factor (factor 100 → 100_000 major units).
     */
    public function cashBreakdown(Request $request): JsonResponse
    {
        $precision = $this->companyMoneyPrecision->current();

        $baseCurrencyId = (int) (
            $request->integer('base_currency_id')
            ?: $this->companyCurrencySettingService->current()?->base_currency_id
        );
        $amountMinor = max(0, (int) $request->integer('amount', 100_000 * $precision->factor));

        $currency = $baseCurrencyId > 0 ? Currency::find($baseCurrencyId) : null;

        $denominations = $baseCurrencyId > 0
            ? CashDenomination::query()
                ->where('currency_id', $baseCurrencyId)
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->get()
            : collect();

        return response()->json([
            'success' => true,
            'data' => CashDenominationBreakdown::build(
                $amountMinor,
                $denominations,
                $currency?->name ?: 'Rupees',
                $currency?->subunit_name ?: 'Paisa',
                $precision->displayScale,
            ),
        ]);
    }

    /**
     * Legacy tenant-shell upsert: create the singleton when absent, otherwise
     * update it.
     */
    public function upsert(UpsertCurrencySettingRequest $request, string $companyId): JsonResponse
    {
        return $this->persist($request, null, true);
    }

    protected function persist(UpsertCurrencySettingRequest $request, ?int $id, bool $upsert = false): JsonResponse
    {
        try {
            $setting = $this->companyCurrencySettingService->persist($request->validated(), $id, $upsert);

            return response()->json([
                'success' => true,
                'message' => 'Currency settings saved',
                'data' => (new CompanyCurrencySettingResource($setting))->resolve(),
            ], $id === null && ! $upsert ? 201 : 200);
        } catch (\Throwable $e) {
            Log::error('Failed to save currency settings', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Currency settings could not be saved.',
            ], 500);
        }
    }
}
