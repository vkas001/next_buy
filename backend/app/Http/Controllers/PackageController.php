<?php

namespace App\Http\Controllers;

use App\Http\Resources\PackageFeatureResource;
use App\Http\Resources\PackageResource;
use App\Models\Package;
use App\Models\PackageFeature;
use App\Services\Api\QueryResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PackageController extends Controller
{
    public function __construct(
        protected QueryResolver $queryResolver
    ) {}

    /**
     * Display a listing of active packages.
     */
    public function index(Request $request)
    {
        $query = Package::query()
            ->ordered();

        // The public catalog only surfaces active packages; the central manager
        // passes `with_inactive=1` so admins can see/edit every package.
        if (! $request->boolean('with_inactive')) {
            $query->active();
        }

        if ($this->queryResolver->wants('features', $request)) {
            $query->with('packageFeatures');
        }

        if ($search = $this->queryResolver->searchTerm($request)) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('display_name', 'like', "%{$search}%");
            });
        }

        if ($this->queryResolver->wantsAllData($request)) {
            $packages = $query->get();
        } else {
            $packages = $query->paginate($request->integer('per_page', 20));
        }

        return PackageResource::collection($packages);
    }

    /**
     * Display the specified package.
     */
    public function show(Request $request, Package $package)
    {
        if ($this->queryResolver->wants('features', $request)) {
            $package->load('packageFeatures');
        }

        return new PackageResource($package);
    }

    /**
     * Compare packages.
     */
    public function compare(Request $request)
    {
        $packages = Package::active()
            ->ordered()
            ->get();

        $allFeatures = PackageFeature::active()
            ->orderBy('category')
            ->orderBy('sort_order')
            ->get()
            ->groupBy('category');

        if ($this->queryResolver->wants('features', $request)) {
            $packages->load('packageFeatures');
        }

        return response()->json([
            'packages' => PackageResource::collection($packages),
            'features' => PackageFeatureResource::collection($allFeatures->flatten()),
            'features_by_category' => $allFeatures->map(function ($features) {
                return PackageFeatureResource::collection($features);
            }),
        ]);
    }

    /**
     * Store a newly created package.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255|unique:packages,name',
            'display_name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'price' => 'required|numeric|min:0',
            'billing_cycle' => 'required|in:monthly,yearly,lifetime',
            'max_users' => 'nullable|integer|min:-1',
            'max_companies' => 'nullable|integer|min:-1',
            'max_storage_mb' => 'nullable|integer|min:-1',
            'max_invoices_per_month' => 'nullable|integer|min:-1',
            'max_clients' => 'nullable|integer|min:-1',
            'feature_ids' => 'nullable|array',
            'feature_ids.*' => 'integer|exists:package_features,id',
            'feature_limits' => 'nullable|array',
            'features' => 'nullable|array',
            'is_active' => 'boolean',
            'sort_order' => 'nullable|integer|min:0',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        $package = Package::create($request->only([
            'name', 'display_name', 'description', 'price', 'billing_cycle',
            'max_users', 'max_companies', 'max_storage_mb', 'max_invoices_per_month',
            'max_clients', 'is_active', 'sort_order',
        ]));

        $this->syncFeatures($package, $request);

        if ($this->queryResolver->wants('features', $request)) {
            $package->load('packageFeatures');
        }

        return response()->json([
            'success' => true,
            'message' => 'Package created successfully',
            'data' => new PackageResource($package),
        ], 201);
    }

    /**
     * Update the specified package.
     */
    public function update(Request $request, Package $package)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'sometimes|string|max:255|unique:packages,name,'.$package->id,
            'display_name' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'price' => 'sometimes|numeric|min:0',
            'billing_cycle' => 'sometimes|in:monthly,yearly,lifetime',
            'max_users' => 'nullable|integer|min:-1',
            'max_companies' => 'nullable|integer|min:-1',
            'max_storage_mb' => 'nullable|integer|min:-1',
            'max_invoices_per_month' => 'nullable|integer|min:-1',
            'max_clients' => 'nullable|integer|min:-1',
            'feature_ids' => 'nullable|array',
            'feature_ids.*' => 'integer|exists:package_features,id',
            'feature_limits' => 'nullable|array',
            'features' => 'nullable|array',
            'is_active' => 'boolean',
            'sort_order' => 'nullable|integer|min:0',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        $package->update($request->only([
            'name', 'display_name', 'description', 'price', 'billing_cycle',
            'max_users', 'max_companies', 'max_storage_mb', 'max_invoices_per_month',
            'max_clients', 'is_active', 'sort_order',
        ]));

        $this->syncFeatures($package, $request);

        if ($this->queryResolver->wants('features', $request)) {
            $package->load('packageFeatures');
        }

        return response()->json([
            'success' => true,
            'message' => 'Package updated successfully',
            'data' => new PackageResource($package),
        ]);
    }

    /**
     * Remove the specified package.
     */
    public function destroy(Package $package)
    {
        if ($package->tenants()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete a package that has active tenants assigned to it.',
            ], 422);
        }

        $package->delete();

        return response()->json([
            'success' => true,
            'message' => 'Package deleted successfully',
        ]);
    }

    /**
     * Get current tenant's package information.
     */
    public function current()
    {
        $tenant = tenant();

        if (! $tenant) {
            return response()->json([
                'error' => 'Tenant not found',
            ], 404);
        }

        $tenant->load('package.packageFeatures');

        return response()->json([
            'tenant' => [
                'id' => $tenant->id,
                'package_id' => $tenant->package_id,
                'package_expires_at' => $tenant->package_expires_at,
                'is_active' => $tenant->is_active,
                'is_package_active' => $tenant->isPackageActive(),
                'max_users' => $tenant->max_users,
                'max_storage_mb' => $tenant->max_storage_mb,
            ],
            'package' => $tenant->package ? new PackageResource($tenant->package) : null,
        ]);
    }

    /**
     * Sync a package's feature entitlements on the pivot (the canonical source
     * of truth for `hasFeature()`), then refresh the denormalized `features`
     * JSON cache. Accepts either `feature_ids` (preferred) or legacy `features`
     * codes; `feature_limits` maps a feature id to its per-package limits.
     */
    private function syncFeatures(Package $package, Request $request): void
    {
        if (! $request->has('feature_ids') && ! $request->has('features')) {
            return;
        }

        $ids = $request->input('feature_ids');

        if ($ids === null) {
            $ids = PackageFeature::query()
                ->whereIn('code', (array) $request->input('features', []))
                ->pluck('id')
                ->all();
        }

        $limits = (array) $request->input('feature_limits', []);

        DB::transaction(function () use ($package, $ids, $limits): void {
            $sync = [];

            foreach ((array) $ids as $id) {
                $sync[(int) $id] = ['limits' => (array) ($limits[$id] ?? $limits[(string) $id] ?? [])];
            }

            $package->packageFeatures()->sync($sync);

            $package->forceFill([
                'features' => $package->packageFeatures()->orderBy('sort_order')->pluck('code')->all(),
            ])->save();
        });
    }
}
