<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hospitality\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Hospitality\Http\Resources\HotelFolioResource;
use Ibiz\Modules\Hospitality\Models\HotelFolio;
use Ibiz\Modules\Hospitality\Models\HotelRoom;
use Ibiz\Modules\Hospitality\Services\FolioService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Company-tier front office: open guest folios, post charge lines and close
 * them. The lifecycle (numbering, server-side totals, open/closed guard) lives
 * in FolioService.
 */
class HotelFolioController extends Controller
{
    public function __construct(private readonly FolioService $service) {}

    public function index(Request $request): JsonResponse
    {
        $query = HotelFolio::query()->with(['room', 'lines']);

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        if ($request->filled('room_id')) {
            $query->where('room_id', (int) $request->input('room_id'));
        }

        if ($request->filled('guest_party_profile_id')) {
            $query->where('guest_party_profile_id', (int) $request->input('guest_party_profile_id'));
        }

        if ($request->filled('reservation_id')) {
            $query->where('reservation_id', (int) $request->input('reservation_id'));
        }

        $query->orderByDesc('id');

        $perPage = min(200, max(1, (int) $request->input('per_page', 20)));

        return response()->json([
            'success' => true,
            'data' => HotelFolioResource::collection($query->paginate($perPage))->resolve(),
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $folio = HotelFolio::query()->with(['room', 'lines'])->findOrFail($id);

        return response()->json(['success' => true, 'data' => (new HotelFolioResource($folio))->resolve()]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate($this->openRules());

        $folio = $this->service->open($validated);
        $folio->load(['room', 'lines']);

        return response()->json([
            'success' => true,
            'message' => 'Folio opened successfully',
            'data' => (new HotelFolioResource($folio))->resolve(),
        ], 201);
    }

    public function addLine(Request $request, string $id): JsonResponse
    {
        $folio = HotelFolio::query()->findOrFail($id);
        $validated = $request->validate($this->lineRules());

        $this->service->addLine($folio, $validated);
        $folio->refresh()->load(['room', 'lines']);

        return response()->json([
            'success' => true,
            'message' => 'Charge posted successfully',
            'data' => (new HotelFolioResource($folio))->resolve(),
        ], 201);
    }

    public function close(string $id): JsonResponse
    {
        $folio = HotelFolio::query()->findOrFail($id);
        $folio = $this->service->close($folio);
        $folio->load(['room', 'lines']);

        return response()->json([
            'success' => true,
            'message' => 'Folio closed successfully',
            'data' => (new HotelFolioResource($folio))->resolve(),
        ]);
    }

    public function postToInvoice(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'sales_document_type_id' => ['nullable', 'integer'],
            'branch_id' => ['nullable', 'integer'],
        ]);

        $folio = HotelFolio::query()->findOrFail($id);
        $folio = $this->service->postToInvoice($folio, (int) $request->user()->id, $validated);
        $folio->load(['room', 'lines']);

        return response()->json([
            'success' => true,
            'message' => 'Folio posted to invoice successfully',
            'data' => (new HotelFolioResource($folio))->resolve(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function openRules(): array
    {
        return [
            'guest_party_profile_id' => ['nullable', 'integer'],
            'reservation_id' => ['nullable', 'integer'],
            'room_id' => ['nullable', 'integer', Rule::exists(HotelRoom::class, 'id')],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function lineRules(): array
    {
        return [
            'description' => ['required', 'string', 'max:255'],
            'quantity' => ['nullable', 'numeric', 'gt:0'],
            'unit_price_minor' => ['required', 'integer', 'min:0'],
        ];
    }
}
