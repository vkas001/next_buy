<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Sales\Http\Requests\StoreSalesDocumentTypeRequest;
use Ibiz\Modules\Sales\Http\Requests\UpdateSalesDocumentTypeRequest;
use Ibiz\Modules\Sales\Http\Resources\SalesDocumentTypeResource;
use Ibiz\Modules\Sales\Models\SalesDocumentType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class SalesDocumentTypeController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = SalesDocumentType::query();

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

        return SalesDocumentTypeResource::collection($query->orderBy('name')->paginate($perPage));
    }

    public function show(string $id): SalesDocumentTypeResource
    {
        return new SalesDocumentTypeResource(SalesDocumentType::findOrFail($id));
    }

    public function store(StoreSalesDocumentTypeRequest $request): JsonResponse
    {
        $type = SalesDocumentType::create($request->validated());

        return (new SalesDocumentTypeResource($type))->response()->setStatusCode(201);
    }

    public function update(UpdateSalesDocumentTypeRequest $request, string $id): SalesDocumentTypeResource
    {
        $type = SalesDocumentType::findOrFail($id);
        $type->update($request->validated());

        return new SalesDocumentTypeResource($type->fresh());
    }

    public function destroy(string $id): Response
    {
        $type = SalesDocumentType::findOrFail($id);

        if ($type->is_system) {
            throw ValidationException::withMessages([
                'id' => ['System sales document types cannot be deleted.'],
            ]);
        }

        $type->delete();

        return response()->noContent();
    }
}
