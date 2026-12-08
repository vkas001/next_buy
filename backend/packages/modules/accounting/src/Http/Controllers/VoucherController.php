<?php

declare(strict_types=1);

namespace Ibiz\Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Services\Accounting\VoucherPostingService;
use Ibiz\Modules\Accounting\Http\Resources\VoucherResource;
use Ibiz\Modules\Accounting\Models\Voucher\Voucher;
use Ibiz\Modules\Accounting\Models\Voucher\VoucherType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Company-tier voucher (journal) entry surface. Listing + a balanced manual
 * entry; operational documents post their own vouchers through the same kernel.
 */
class VoucherController extends Controller
{
    public function __construct(
        protected VoucherPostingService $posting,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Voucher::query()->withCount('voucherDetails');

        if ($request->filled('voucher_type_id')) {
            $query->where('voucher_type_id', $request->integer('voucher_type_id'));
        }

        if ($request->filled('from')) {
            $query->whereDate('date', '>=', $request->input('from'));
        }

        if ($request->filled('to')) {
            $query->whereDate('date', '<=', $request->input('to'));
        }

        if ($request->filled('search')) {
            $search = (string) $request->input('search');
            $query->where(function ($builder) use ($search): void {
                $builder->where('number', 'like', "%{$search}%")
                    ->orWhere('reference', 'like', "%{$search}%")
                    ->orWhere('narration', 'like', "%{$search}%");
            });
        }

        $perPage = min(200, max(1, (int) $request->input('per_page', 20)));

        return VoucherResource::collection($query->orderByDesc('date')->orderByDesc('id')->paginate($perPage));
    }

    public function show(string $id): VoucherResource
    {
        return new VoucherResource(Voucher::with('voucherDetails')->findOrFail($id));
    }

    /**
     * Post a balanced manual voucher through the shared posting kernel.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'voucher_type_id' => ['required', 'integer', Rule::exists(VoucherType::class, 'id')],
            'date' => ['nullable', 'date'],
            'narration' => ['nullable', 'string'],
            'reference' => ['nullable', 'string', 'max:255'],
            'entries' => ['required', 'array', 'min:2'],
            'entries.*.account_id' => ['required', 'integer'],
            'entries.*.type' => ['required', 'string', Rule::in(['D', 'C'])],
            'entries.*.amount' => ['required', 'integer', 'min:1'],
            'entries.*.narration' => ['nullable', 'string'],
        ]);

        try {
            $voucher = $this->posting->post([
                'voucher_type_id' => (int) $validated['voucher_type_id'],
                'number' => 'V-'.now()->format('YmdHis').'-'.random_int(1000, 9999),
                'date' => $validated['date'] ?? now()->toDateString(),
                'narration' => $validated['narration'] ?? null,
                'reference' => $validated['reference'] ?? null,
                'source_type' => 'manual',
                'source_id' => 0,
                'entries' => $validated['entries'],
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'data' => (new VoucherResource($voucher))->resolve(),
        ], 201);
    }
}
