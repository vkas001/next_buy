<?php

declare(strict_types=1);

namespace Ibiz\Modules\Performance\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Performance\Http\Resources\IncrementMappingResource;
use Ibiz\Modules\Performance\Models\PerfIncrementMapping;
use Ibiz\Modules\Performance\Services\PerformanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PerfIncrementMappingController extends ModuleCrudController
{
    public function __construct(private readonly PerformanceService $service) {}

    protected string $model = PerfIncrementMapping::class;

    protected string $resource = IncrementMappingResource::class;

    protected string $label = 'Increment mapping';

    /** @var array<int, string> */
    protected array $searchable = ['name'];

    /** @var array<int, string> */
    protected array $orderBy = ['min_score', 'id'];

    protected bool $supportsActiveFilter = true;

    /**
     * Resolve the active increment band for a score (data lookup only).
     */
    public function resolve(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'score' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);

        $band = $this->service->resolveIncrement((float) $validated['score']);

        return response()->json([
            'success' => true,
            'data' => $band ? (new IncrementMappingResource($band))->resolve() : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'min_score' => ['required', 'numeric', 'min:0', 'max:100'],
            'max_score' => ['required', 'numeric', 'min:0', 'max:100', 'gte:min_score'],
            'increment_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'increment_amount_minor' => ['nullable', 'integer'],
            'is_active' => ['boolean'],
        ];
    }
}
