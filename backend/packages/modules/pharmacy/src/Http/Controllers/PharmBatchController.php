<?php

declare(strict_types=1);

namespace Ibiz\Modules\Pharmacy\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Pharmacy\Http\Resources\PharmBatchResource;
use Ibiz\Modules\Pharmacy\Models\PharmBatch;
use Ibiz\Modules\Pharmacy\Models\PharmDrug;
use Ibiz\Modules\Pharmacy\Services\PharmacyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PharmBatchController extends ModuleCrudController
{
    protected string $model = PharmBatch::class;

    protected string $resource = PharmBatchResource::class;

    protected string $label = 'Batch';

    /** @var array<int, string> */
    protected array $searchable = ['batch_no'];

    /** @var array<int, string> */
    protected array $orderBy = ['expiry_date', 'id'];

    protected bool $supportsActiveFilter = false;

    /** @var array<int, string> */
    protected array $with = ['drug'];

    public function __construct(private readonly PharmacyService $service) {}

    public function addStock(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'quantity' => ['required', 'numeric', 'gt:0'],
            'cost_minor' => ['nullable', 'integer', 'min:0'],
            'mrp_minor' => ['nullable', 'integer', 'min:0'],
        ]);

        $batch = PharmBatch::query()->findOrFail($id);

        $batch = $this->service->receiveStock(
            $batch,
            (float) $validated['quantity'],
            isset($validated['cost_minor']) ? (int) $validated['cost_minor'] : null,
            isset($validated['mrp_minor']) ? (int) $validated['mrp_minor'] : null,
        );

        return response()->json([
            'success' => true,
            'message' => 'Batch stock received successfully',
            'data' => (new PharmBatchResource($batch->load('drug')))->resolve(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        $drugId = request()->input('drug_id');

        return [
            'drug_id' => ['required', 'integer', Rule::exists(PharmDrug::class, 'id')],
            'batch_no' => [
                'required', 'string', 'max:100',
                Rule::unique(PharmBatch::class, 'batch_no')
                    ->where(fn ($query) => $query->where('drug_id', $drugId))
                    ->ignore($id),
            ],
            'expiry_date' => ['required', 'date'],
            'quantity_received' => ['required', 'numeric', 'min:0'],
            'cost_minor' => ['nullable', 'integer', 'min:0'],
            'mrp_minor' => ['nullable', 'integer', 'min:0'],
            'status' => ['nullable', Rule::in(PharmBatch::STATUSES)],
        ];
    }
}
