<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Http\Controllers;

use Ibiz\Modules\Integrations\Http\Resources\IntegrationDefinitionResource;
use Ibiz\Modules\Integrations\Models\IntegrationDefinition;
use Ibiz\Modules\Integrations\Services\IntegrationProviderRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class IntegrationProviderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $definitions = IntegrationDefinition::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('display_name')
            ->get();

        $registered = array_flip(app(IntegrationProviderRegistry::class)->keys());

        $data = $definitions->map(function (IntegrationDefinition $definition) use ($registered): array {
            return array_merge(
                (new IntegrationDefinitionResource($definition))->toArray(request()),
                ['provider_registered' => isset($registered[$definition->key])],
            );
        })->values()->all();

        return response()->json(['success' => true, 'data' => $data]);
    }
}
