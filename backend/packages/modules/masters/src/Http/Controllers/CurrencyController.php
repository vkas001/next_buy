<?php

namespace Ibiz\Modules\Masters\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Masters\Http\Requests\StoreOrUpdateCurrencyRequest;
use Ibiz\Modules\Masters\Http\Resources\CurrencyResource;
use Ibiz\Modules\Masters\Models\Currency;
use Ibiz\Modules\Masters\Services\CurrencyService;
use Ibiz\Modules\Masters\Services\NrbCurrencyApiService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Currency register HTTP surface.
 *
 * Thin by design: search/filter/pagination and writes live in CurrencyService,
 * the NRB exchange-rate feed in NrbCurrencyApiService, serialization in
 * CurrencyResource.
 */
class CurrencyController extends Controller
{
    public function __construct(
        protected CurrencyService $currencyService,
        protected NrbCurrencyApiService $nrbCurrencyApiService
    ) {}

    public function index(Request $request)
    {
        try {
            return CurrencyResource::collection(
                $this->currencyService->listing(
                    $request->query('search'),
                    $request->has('is_active') ? $request->boolean('is_active') : null,
                    $request->query('per_page', 20),
                )
            );
        } catch (\Exception $e) {
            Log::error('Failed to list currencies', ['error' => $e->getMessage()]);

            return response()->json(['message' => 'An error occurred: '.$e->getMessage()], 500);
        }
    }

    public function store(StoreOrUpdateCurrencyRequest $request)
    {
        try {
            $currency = $this->currencyService->create($request->validated());

            return response()->json([
                'message' => 'Currency created successfully',
                'data' => new CurrencyResource($currency),
            ], 201);
        } catch (\Exception $e) {
            Log::error('Failed to create currency', ['error' => $e->getMessage()]);

            return response()->json(['message' => 'An error occurred: '.$e->getMessage()], 500);
        }
    }

    public function update(StoreOrUpdateCurrencyRequest $request, $currency)
    {
        try {
            $currency = $this->currencyService->update(Currency::findOrFail($currency), $request->validated());

            return response()->json([
                'message' => 'Currency updated successfully',
                'data' => new CurrencyResource($currency),
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to update currency', ['currency' => $currency, 'error' => $e->getMessage()]);

            return response()->json(['message' => 'An error occurred: '.$e->getMessage()], 500);
        }
    }

    public function exchangeRates(Request $request)
    {
        try {
            $currency = strtoupper($request->string('currency')->trim()->toString());
            $allowedCurrencies = $this->nrbCurrencyApiService->allowedCurrencyCodes();
            $from = $request->query('from');
            $to = $request->query('to');
            $page = max(1, (int) $request->integer('page', 1));
            $perPage = min(100, max(1, (int) $request->integer('per_page', 20)));

            $response = $this->nrbCurrencyApiService->normalizeRatesResponse(
                $this->nrbCurrencyApiService->fetchRates($from, $to, $page, $perPage)
            );

            $response['data']['payload'] = $this->nrbCurrencyApiService->filterPayloadByAllowedCurrencies(
                $response['data']['payload'] ?? [],
                $allowedCurrencies
            );

            $params = [
                'currency' => $currency !== '' ? $currency : null,
                'from' => $from,
                'to' => $to,
                'page' => (string) $page,
                'per_page' => (string) $perPage,
            ];

            if ($currency !== '') {
                if (! in_array($currency, $allowedCurrencies, true)) {
                    $payload = [];
                    $pagination = [
                        'page' => $page,
                        'pages' => 0,
                        'total' => 0,
                        'links' => ['prev' => null, 'next' => null],
                    ];
                } else {
                    $filteredPayload = $this->nrbCurrencyApiService->filterPayloadByCurrency($response['data']['payload'] ?? [], $currency);
                    $paginated = $this->nrbCurrencyApiService->paginatePayload(
                        $filteredPayload,
                        $page,
                        $perPage,
                        fn ($pageNumber) => $request->fullUrlWithQuery(['page' => $pageNumber, 'per_page' => $perPage])
                    );
                    $payload = $paginated['items'];
                    $pagination = $paginated['meta'];
                }

                return response()->json([
                    'status' => ['code' => 200],
                    'errors' => ['validation' => null],
                    'params' => $params,
                    'data' => ['payload' => $payload],
                    'pagination' => $pagination,
                ]);
            }

            return response()->json([
                'status' => ['code' => 200],
                'errors' => ['validation' => null],
                'params' => $params,
                'data' => ['payload' => $response['data']['payload'] ?? []],
                'pagination' => [
                    'page' => $page,
                    'pages' => 0,
                    'total' => 0,
                    'links' => ['prev' => null, 'next' => null],
                ],
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to fetch currency exchange rates', ['error' => $e->getMessage()]);

            return response()->json([
                'status' => ['code' => 500],
                'errors' => ['validation' => $e->getMessage()],
                'params' => [
                    'currency' => $request->query('currency'),
                    'from' => $request->query('from'),
                    'to' => $request->query('to'),
                    'page' => (string) $request->query('page', '1'),
                    'per_page' => (string) $request->query('per_page', '100'),
                ],
                'data' => ['payload' => []],
                'pagination' => [
                    'page' => max(1, (int) $request->query('page', 1)),
                    'pages' => 0,
                    'total' => 0,
                    'links' => ['prev' => null, 'next' => null],
                ],
            ], 500);
        }
    }

    public function changeStatus(Request $request, $currencyId)
    {
        try {
            $currency = $this->currencyService->toggleStatus(Currency::findOrFail($currencyId));

            return response()->json([
                'message' => 'Currency status updated successfully',
                'data' => new CurrencyResource($currency),
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to toggle currency status', ['currency_id' => $currencyId, 'error' => $e->getMessage()]);

            return response()->json(['message' => 'An error occurred: '.$e->getMessage()], 500);
        }
    }

    public function show($currency)
    {
        return new CurrencyResource(Currency::findOrFail($currency));
    }

    public function destroy($currency)
    {
        try {
            $this->currencyService->delete(Currency::findOrFail($currency));

            return response()->json(['message' => 'Currency deleted successfully']);
        } catch (QueryException $e) {
            Log::error('Failed to delete currency', ['currency' => $currency, 'error' => $e->getMessage()]);

            return response()->json([
                'message' => 'This currency is referenced by existing records and cannot be deleted.',
            ], 422);
        } catch (\Throwable $e) {
            Log::error('Failed to delete currency', ['currency' => $currency, 'error' => $e->getMessage()]);

            return response()->json(['message' => 'Currency could not be deleted.'], 500);
        }
    }
}
