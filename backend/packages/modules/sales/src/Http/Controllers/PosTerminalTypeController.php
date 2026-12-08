<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Terminal\TerminalType;
use Ibiz\Modules\Sales\Http\Requests\StoreTerminalTypeRequest;
use Ibiz\Modules\Sales\Http\Requests\UpdateTerminalTypeRequest;
use Ibiz\Modules\Sales\Http\Resources\TerminalTypeResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * Terminal types classify a till (e.g. "Till", "Mobile", "Self-checkout").
 * They are company-tier master data: every terminal must reference one.
 */
class PosTerminalTypeController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = TerminalType::query();

        if ($request->filled('search')) {
            $search = (string) $request->input('search');

            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        return TerminalTypeResource::collection(
            $query->withCount('terminals')->orderBy('name')->get()
        );
    }

    public function show(string $id): TerminalTypeResource
    {
        return new TerminalTypeResource(
            TerminalType::query()->withCount('terminals')->findOrFail($id)
        );
    }

    public function store(StoreTerminalTypeRequest $request): JsonResponse
    {
        $type = TerminalType::query()->create($request->validatedWithDefaults());

        return (new TerminalTypeResource($type->loadCount('terminals')))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateTerminalTypeRequest $request, string $id): TerminalTypeResource
    {
        $type = TerminalType::query()->findOrFail($id);
        $type->update($request->validated());

        return new TerminalTypeResource($type->fresh()->loadCount('terminals'));
    }

    public function destroy(string $id): Response
    {
        $type = TerminalType::query()->findOrFail($id);

        // `terminals.terminal_type_id` cascades on delete, so refuse while any
        // terminal still points at this type rather than silently orphaning them.
        if ($type->terminals()->exists()) {
            throw ValidationException::withMessages([
                'id' => ['Terminal types with registered terminals cannot be deleted. Deactivate it instead.'],
            ]);
        }

        $type->delete();

        return response()->noContent();
    }
}
