<?php

namespace App\Http\Controllers;

use App\Models\Package;
use App\Models\PackageFeature;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class PackageFeatureController extends Controller
{
    /**
     * Valid category keys (mirrors config('packages.feature_categories')).
     *
     * @return array<int, string>
     */
    private function categoryKeys(): array
    {
        return array_keys(config('packages.feature_categories', []));
    }

    public function index(Request $request)
    {
        $query = PackageFeature::query();

        if ($request->filled('category')) {
            $query->where('category', $request->string('category'));
        }

        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        if ($request->has('is_core')) {
            $query->where('is_core', $request->boolean('is_core'));
        }

        if ($request->filled('search')) {
            $search = (string) $request->string('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'LIKE', '%'.$search.'%')
                    ->orWhere('code', 'LIKE', '%'.$search.'%');
            });
        }

        $query->orderBy('category')->orderBy('sort_order');

        // `all=1` / `per_page=0` returns the whole registry (feature picker);
        // otherwise paginate.
        if ($request->boolean('all') || $request->integer('per_page') === 0) {
            return response()->json(['data' => $query->get()]);
        }

        $perPage = $request->integer('per_page') ?: 20;

        return response()->json($query->paginate($perPage));
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'code' => 'required|string|max:255|unique:package_features,code',
            'name' => 'required|string|max:255',
            'category' => ['nullable', 'string', Rule::in($this->categoryKeys())],
            'description' => 'nullable|string',
            'is_core' => 'boolean',
            'sort_order' => 'nullable|integer|min:0',
            'is_active' => 'boolean',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        try {
            $feature = PackageFeature::create($validator->validated());

            return response()->json($feature, 201);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'Unable to create the feature.'], 500);
        }
    }

    public function show(PackageFeature $packageFeature)
    {
        return response()->json($packageFeature->load('packages'));
    }

    public function update(Request $request, PackageFeature $packageFeature)
    {
        $validator = Validator::make($request->all(), [
            'code' => 'sometimes|string|max:255|unique:package_features,code,'.$packageFeature->id,
            'name' => 'sometimes|string|max:255',
            'category' => ['nullable', 'string', Rule::in($this->categoryKeys())],
            'description' => 'nullable|string',
            'is_core' => 'boolean',
            'sort_order' => 'nullable|integer|min:0',
            'is_active' => 'boolean',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        try {
            $packageFeature->update($validator->validated());

            return response()->json($packageFeature);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'Unable to update the feature.'], 500);
        }
    }

    public function destroy(PackageFeature $packageFeature)
    {
        if ($packageFeature->is_core) {
            return response()->json([
                'success' => false,
                'message' => 'Core features cannot be deleted.',
            ], 422);
        }

        try {
            // Detach from all packages before deleting.
            $packageFeature->packages()->detach();
            $packageFeature->delete();

            return response()->json(['message' => 'Package feature deleted successfully']);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'Unable to delete the feature.'], 500);
        }
    }

    /**
     * Attach a feature to a package with optional limits.
     */
    public function attachToPackage(Request $request, PackageFeature $packageFeature)
    {
        $validator = Validator::make($request->all(), [
            'package_id' => 'required|exists:packages,id',
            'limits' => 'nullable|array',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        try {
            $packageFeature->packages()->syncWithoutDetaching([
                $request->package_id => ['limits' => (array) ($request->limits ?? [])],
            ]);

            // Refresh the package's denormalized code cache.
            $package = Package::find($request->package_id);
            $package?->forceFill([
                'features' => $package->packageFeatures()->orderBy('sort_order')->pluck('code')->all(),
            ])->save();

            return response()->json([
                'success' => true,
                'message' => 'Feature attached to package successfully',
            ]);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'Unable to attach the feature.'], 500);
        }
    }

    /**
     * Detach a feature from a package.
     */
    public function detachFromPackage(Request $request, PackageFeature $packageFeature)
    {
        $validator = Validator::make($request->all(), [
            'package_id' => 'required|exists:packages,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        try {
            $packageFeature->packages()->detach($request->package_id);

            $package = Package::find($request->package_id);
            $package?->forceFill([
                'features' => $package->packageFeatures()->orderBy('sort_order')->pluck('code')->all(),
            ])->save();

            return response()->json([
                'success' => true,
                'message' => 'Feature detached from package successfully',
            ]);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'Unable to detach the feature.'], 500);
        }
    }
}
