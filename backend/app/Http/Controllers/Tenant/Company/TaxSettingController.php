<?php

namespace App\Http\Controllers\Tenant\Company;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\Company\StoreTaxSettingRequest;
use App\Http\Requests\Tenant\Company\UpdateTaxSettingRequest;
use Ibiz\Modules\Setup\Models\TaxSetting;
use App\Traits\DispatchesTenantEntityEvents;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * TaxSettingController
 *
 * CRUD for the tax_settings table. The table lives in the ACTIVE COMPANY
 * database (CompanyScoped) â€” there is exactly one settings row per company,
 * so no company_id scoping is needed; the context middleware guarantees the
 * connection points at the right company.
 */
class TaxSettingController extends Controller
{
    use DispatchesTenantEntityEvents;

    /**
     * List tax settings (context-scoped).
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = TaxSetting::query();

            if ($request->has('enable_vat')) {
                $query->where('enable_vat', $request->boolean('enable_vat'));
            }

            if ($request->has('is_active')) {
                $query->where('is_active', $request->boolean('is_active'));
            }

            if ($request->filled('per_page')) {
                return response()->json(
                    $query->paginate($request->integer('per_page'))
                );
            }

            return response()->json($query->get());
        } catch (\Exception $e) {
            return response()->json(['message' => 'An error occurred: '.$e->getMessage()], 500);
        }
    }

    public function show(TaxSetting $taxSetting): JsonResponse
    {
        return response()->json($taxSetting);
    }

    /**
     * Create or update the single settings row for the active company.
     */
    public function store(StoreTaxSettingRequest $request): JsonResponse
    {
        try {
            $data = $request->validated();
            $enableVat = (bool) ($data['enable_vat'] ?? false);

            $setting = TaxSetting::first();
            $payload = [
                'enable_vat' => $enableVat,
                'tin' => $data['tin'] ?? null,
                'additional_tax_caption' => $enableVat ? ($data['additional_tax_caption'] ?? null) : null,
                'default_tax_rate_1' => $enableVat ? (float) ($data['default_tax_rate_1'] ?? 0) : 0,
                'default_tax_rate_2' => $enableVat ? (float) ($data['default_tax_rate_2'] ?? 0) : 0,
                'is_active' => $data['is_active'] ?? true,
            ];

            if ($setting) {
                $setting->update($payload);
            } else {
                $setting = TaxSetting::create($payload);
            }

            $companyId = (int) config('tenant.company_id');
            $this->entityEvent(
                entityType: 'tax-settings',
                entityId: $setting->id,
                action: $setting->wasRecentlyCreated ? 'created' : 'updated',
                moduleKey: 'core',
                companyId: $companyId,
                payload: ['enable_vat' => $enableVat],
                invalidates: [
                    "tax-settings:{$companyId}",
                    "company:{$companyId}",
                    "dashboard:company:{$companyId}",
                ],
            );

            return response()->json($setting, $setting->wasRecentlyCreated ? 201 : 200);
        } catch (\Exception $e) {
            return response()->json(['message' => 'An error occurred: '.$e->getMessage()], 500);
        }
    }

    public function update(UpdateTaxSettingRequest $request, TaxSetting $taxSetting): JsonResponse
    {
        try {
            $taxSetting->update($request->validated());

            return response()->json($taxSetting);
        } catch (\Exception $e) {
            return response()->json(['message' => 'An error occurred: '.$e->getMessage()], 500);
        }
    }

    public function destroy(TaxSetting $taxSetting): JsonResponse
    {
        try {
            $taxSetting->delete();

            return response()->json(['message' => 'Tax setting deleted successfully.']);
        } catch (\Exception $e) {
            return response()->json(['message' => 'An error occurred: '.$e->getMessage()], 500);
        }
    }

    // -------------------------------------------------------------------------
    // Company-scoped convenience endpoints (route company param kept for URL
    // compatibility; the query is inherently scoped by the company database).
    // -------------------------------------------------------------------------

    public function showForCompany(): JsonResponse
    {
        try {
            $setting = TaxSetting::forCurrentCompany();

            if (! $setting) {
                return response()->json([
                    'message' => 'Tax setting not configured for this company.',
                ], 404);
            }

            return response()->json($setting);
        } catch (\Exception $e) {
            return response()->json(['message' => 'An error occurred: '.$e->getMessage()], 500);
        }
    }

    public function storeForCompany(StoreTaxSettingRequest $request): JsonResponse
    {
        try {
            $validated = $request->validated();
            $enableVat = $request->boolean('enable_vat');

            $setting = TaxSetting::forCurrentCompany();
            $payload = [
                'enable_vat' => $enableVat,
                'tin' => $validated['tin'] ?? null,
                'additional_tax_caption' => $enableVat ? ($validated['additional_tax_caption'] ?? null) : null,
                'default_tax_rate_1' => $enableVat ? ($validated['default_tax_rate_1'] ?? 0) : 0,
                'default_tax_rate_2' => $enableVat ? ($validated['default_tax_rate_2'] ?? 0) : 0,
                'is_active' => $validated['is_active'] ?? true,
            ];

            if ($setting) {
                $setting->update($payload);
            } else {
                $setting = TaxSetting::create($payload);
            }

            return response()->json($setting);
        } catch (\Exception $e) {
            return response()->json(['message' => 'An error occurred: '.$e->getMessage()], 500);
        }
    }
}

