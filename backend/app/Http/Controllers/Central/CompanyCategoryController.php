<?php

declare(strict_types=1);

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Tenant;
use App\Models\Tenant\CompanyCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * Central-admin management of a tenant's industry categories (§2.9 admin page).
 *
 * company_categories lives in the tenant DB, so tenancy is initialized inside
 * each action (mirroring CentralUserAssignmentController). Route params are
 * explicit strings — no implicit binding before tenancy initializes.
 */
class CompanyCategoryController extends Controller
{
    /**
     * List a tenant's company categories (with vocabulary).
     */
    public function index(string $tenantId): JsonResponse
    {
        $tenant = Tenant::findOrFail($tenantId);
        tenancy()->initialize($tenant);

        try {
            $categories = CompanyCategory::query()
                ->orderBy('display_name')
                ->get()
                ->map(fn (CompanyCategory $category) => $this->shape($category));

            tenancy()->end();

            return response()->json(['success' => true, 'data' => $categories]);
        } catch (Throwable $e) {
            tenancy()->end();

            return response()->json(['message' => $e->getMessage()], 500);
        }
    }

    /**
     * Store a new company category for the tenant.
     */
    public function store(Request $request, string $tenantId): JsonResponse
    {
        $data = $this->validateData($request);

        $tenant = Tenant::findOrFail($tenantId);
        tenancy()->initialize($tenant);

        try {
            $exists = CompanyCategory::query()->where('key', $data['key'])->exists();
            if ($exists) {
                tenancy()->end();

                return response()->json(['message' => "Category key [{$data['key']}] already exists."], 422);
            }

            $category = CompanyCategory::query()->create($data);
            tenancy()->end();

            return response()->json(['success' => true, 'data' => $this->shape($category)], 201);
        } catch (Throwable $e) {
            tenancy()->end();

            return response()->json(['message' => $e->getMessage()], 500);
        }
    }

    /**
     * Update a company category.
     */
    public function update(Request $request, string $tenantId, string $key): JsonResponse
    {
        $data = $this->validateData($request, $key);

        $tenant = Tenant::findOrFail($tenantId);
        tenancy()->initialize($tenant);

        try {
            $category = CompanyCategory::query()->where('key', $key)->first();

            if (! $category) {
                tenancy()->end();

                return response()->json(['message' => 'Category not found.'], 404);
            }

            $category->update($data);
            tenancy()->end();

            return response()->json(['success' => true, 'data' => $this->shape($category)]);
        } catch (Throwable $e) {
            tenancy()->end();

            return response()->json(['message' => $e->getMessage()], 500);
        }
    }

    /**
     * Delete a company category.
     */
    public function destroy(string $tenantId, string $key): JsonResponse
    {
        $tenant = Tenant::findOrFail($tenantId);
        tenancy()->initialize($tenant);

        try {
            $category = CompanyCategory::query()->where('key', $key)->first();

            if (! $category) {
                tenancy()->end();

                return response()->json(['message' => 'Category not found.'], 404);
            }

            $usedByCompanies = Company::query()->where('category', $key)->count();

            if ($usedByCompanies > 0) {
                tenancy()->end();

                return response()->json([
                    'message' => "Category [{$key}] is assigned to {$usedByCompanies} company(ies) and cannot be deleted.",
                ], 422);
            }

            $category->delete();
            tenancy()->end();

            return response()->json(['success' => true, 'message' => 'Category deleted.']);
        } catch (Throwable $e) {
            tenancy()->end();

            return response()->json(['message' => $e->getMessage()], 500);
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function validateData(Request $request, ?string $ignoreKey = null): array
    {
        return $request->validate([
            'key' => ['required', 'string', 'max:100', 'regex:/^[a-z][a-z0-9_]*$/'],
            'display_name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'vocabulary' => ['nullable', 'array'],
            'is_active' => ['nullable', 'boolean'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function shape(CompanyCategory $category): array
    {
        return [
            'key' => $category->key,
            'display_name' => $category->display_name,
            'description' => $category->description,
            'vocabulary' => $category->vocabulary,
            'is_active' => (bool) $category->is_active,
        ];
    }
}
