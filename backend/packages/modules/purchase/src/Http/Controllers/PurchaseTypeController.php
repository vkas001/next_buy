<?php

declare(strict_types=1);

namespace Ibiz\Modules\Purchase\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Purchase\Http\Requests\StorePurchaseTypeRequest;
use Ibiz\Modules\Purchase\Http\Requests\UpdatePurchaseTypeRequest;
use Ibiz\Modules\Purchase\Http\Resources\PurchaseTypeResource;
use Ibiz\Modules\Purchase\Models\PurchaseType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class PurchaseTypeController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = PurchaseType::query();

        if ($request->filled('search')) {
            $search = (string) $request->input('search');
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('alias', 'like', "%{$search}%");
            });
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        $perPage = min(200, max(1, (int) $request->input('per_page', 20)));

        return PurchaseTypeResource::collection($query->orderBy('name')->paginate($perPage));
    }

    public function show(string $id): PurchaseTypeResource
    {
        return new PurchaseTypeResource(PurchaseType::findOrFail($id));
    }

    public function store(StorePurchaseTypeRequest $request): JsonResponse
    {
        $purchaseType = PurchaseType::create($request->validated());

        return (new PurchaseTypeResource($purchaseType))->response()->setStatusCode(201);
    }

    public function update(UpdatePurchaseTypeRequest $request, string $id): PurchaseTypeResource
    {
        $purchaseType = PurchaseType::findOrFail($id);
        $purchaseType->update($request->validated());

        return new PurchaseTypeResource($purchaseType->fresh());
    }

    public function destroy(string $id): Response
    {
        $purchaseType = PurchaseType::findOrFail($id);

        if ($purchaseType->is_system) {
            throw ValidationException::withMessages([
                'id' => ['System purchase types cannot be deleted.'],
            ]);
        }

        $purchaseType->delete();

        return response()->noContent();
    }
}
