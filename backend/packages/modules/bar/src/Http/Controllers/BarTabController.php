<?php

declare(strict_types=1);

namespace Ibiz\Modules\Bar\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Bar\Http\Resources\BarTabResource;
use Ibiz\Modules\Bar\Models\BarTab;
use Ibiz\Modules\Bar\Models\BarTable;
use Ibiz\Modules\Bar\Services\BarService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Company-tier bar tabs: open a tab (table/guest), list/show, and close it.
 * The lifecycle + total roll-up live in BarService.
 */
class BarTabController extends Controller
{
    public function __construct(private readonly BarService $service) {}

    public function index(Request $request): JsonResponse
    {
        $query = BarTab::query()->with(['orders']);

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        if ($request->filled('table_id')) {
            $query->where('table_id', (int) $request->input('table_id'));
        }

        $query->orderByDesc('opened_at')->orderByDesc('id');

        $perPage = min(200, max(1, (int) $request->input('per_page', 20)));

        return response()->json([
            'success' => true,
            'data' => BarTabResource::collection($query->paginate($perPage))->resolve(),
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $tab = BarTab::query()->with(['orders.lines'])->findOrFail($id);

        return response()->json(['success' => true, 'data' => (new BarTabResource($tab))->resolve()]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'table_id' => ['nullable', 'integer', Rule::exists(BarTable::class, 'id')],
            'name' => ['required', 'string', 'max:255'],
            'terminal_id' => ['nullable', 'integer'],
            'reservation_id' => ['nullable', 'integer'],
        ]);

        $tab = $this->service->openTab($validated);
        $tab->load('orders');

        return response()->json([
            'success' => true,
            'message' => 'Tab opened successfully',
            'data' => (new BarTabResource($tab))->resolve(),
        ], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $tab = BarTab::query()->findOrFail($id);

        if (! $tab->isOpen()) {
            return response()->json(['success' => false, 'message' => 'A closed tab cannot be edited.'], 422);
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
        ]);

        $tab->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Tab updated successfully',
            'data' => (new BarTabResource($tab->refresh()->load('orders')))->resolve(),
        ]);
    }

    public function destroy(string $id): JsonResponse
    {
        $tab = BarTab::query()->findOrFail($id);
        $tab->delete();

        return response()->json(['success' => true, 'message' => 'Tab deleted successfully']);
    }

    public function close(string $id): JsonResponse
    {
        $tab = BarTab::query()->findOrFail($id);
        $tab = $this->service->closeTab($tab);

        return response()->json([
            'success' => true,
            'message' => 'Tab closed successfully',
            'data' => (new BarTabResource($tab->load('orders')))->resolve(),
        ]);
    }
}
