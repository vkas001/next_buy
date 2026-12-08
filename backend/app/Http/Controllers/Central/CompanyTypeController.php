<?php

declare(strict_types=1);

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Models\CompanyType;
use App\Services\Central\CompanyTypeBundleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Central canonical company types (platform taxonomy) + their module bundle.
 */
class CompanyTypeController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = CompanyType::query()->ordered();

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($builder) use ($search): void {
                $builder->where('key', 'like', "%{$search}%")
                    ->orWhere('display_name', 'like', "%{$search}%");
            });
        }

        if (! $request->boolean('with_inactive')) {
            $query->active();
        }

        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);
        $page = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $page->items(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validateData($request);
        $type = CompanyType::query()->create($data);

        return response()->json(['success' => true, 'data' => $type], 201);
    }

    public function update(Request $request, string $key): JsonResponse
    {
        $type = CompanyType::query()->where('key', $key)->firstOrFail();
        $type->update($this->validateData($request, $type->id));

        return response()->json(['success' => true, 'data' => $type]);
    }

    public function destroy(string $key): JsonResponse
    {
        $type = CompanyType::query()->where('key', $key)->firstOrFail();
        $type->delete();

        return response()->json(['success' => true, 'message' => 'Company type deleted.']);
    }

    public function bundle(string $key, CompanyTypeBundleService $service): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $service->bundle($key)]);
    }

    public function bump(string $key, CompanyTypeBundleService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'bundle_version' => $service->bump($key),
        ]);
    }

    public function apply(string $key, CompanyTypeBundleService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Bundle applied to existing companies.',
            'data' => $service->apply($key),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateData(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'key' => [
                'required', 'string', 'max:100', 'regex:/^[a-z][a-z0-9_]*$/',
                Rule::unique('company_types', 'key')->ignore($ignoreId),
            ],
            'display_name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'vocabulary' => ['nullable', 'array'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer'],
        ]);
    }
}
