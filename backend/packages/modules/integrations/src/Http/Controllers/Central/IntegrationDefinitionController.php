<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Http\Controllers\Central;

use Ibiz\Modules\Integrations\Http\Requests\StoreIntegrationDefinitionRequest;
use Ibiz\Modules\Integrations\Http\Requests\UpdateIntegrationDefinitionRequest;
use Ibiz\Modules\Integrations\Http\Resources\IntegrationDefinitionResource;
use Ibiz\Modules\Integrations\Models\IntegrationDefinition;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class IntegrationDefinitionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = IntegrationDefinition::query();

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($builder) use ($search): void {
                $builder->where('key', 'like', "%{$search}%")
                    ->orWhere('display_name', 'like', "%{$search}%")
                    ->orWhere('vendor', 'like', "%{$search}%");
            });
        }

        if ($request->has('with_inactive')) {
            // include inactive
        } else {
            $query->where('is_active', true);
        }

        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);
        $page = $query->orderBy('sort_order')->orderBy('display_name')->paginate($perPage);

        return response()->json([
            'data' => IntegrationDefinitionResource::collection($page->items())->resolve(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function store(StoreIntegrationDefinitionRequest $request): JsonResponse
    {
        $definition = IntegrationDefinition::create($request->validated());

        return response()->json(['success' => true, 'data' => new IntegrationDefinitionResource($definition)], 201);
    }

    public function update(UpdateIntegrationDefinitionRequest $request, int|string $definition): JsonResponse
    {
        $model = IntegrationDefinition::query()->findOrFail((int) $definition);
        $model->fill($request->validated())->save();

        return response()->json(['success' => true, 'data' => new IntegrationDefinitionResource($model)]);
    }

    public function destroy(int|string $definition): JsonResponse
    {
        IntegrationDefinition::query()->findOrFail((int) $definition)->delete();

        return response()->json(['success' => true]);
    }
}
