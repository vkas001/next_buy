<?php

declare(strict_types=1);

namespace Ibiz\Modules\Loyalty\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\Loyalty\Http\Resources\LoyaltyAccountResource;
use Ibiz\Modules\Loyalty\Http\Resources\LoyaltyEntryResource;
use Ibiz\Modules\Loyalty\Http\Resources\LoyaltyRedemptionResource;
use Ibiz\Modules\Loyalty\Models\LoyaltyAccount;
use Ibiz\Modules\Loyalty\Models\LoyaltyEntry;
use Ibiz\Modules\Loyalty\Models\LoyaltyReward;
use Ibiz\Modules\Loyalty\Services\LoyaltyService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LoyaltyAccountController extends ModuleCrudController
{
    public function __construct(private readonly LoyaltyService $service) {}

    protected string $model = LoyaltyAccount::class;

    protected string $resource = LoyaltyAccountResource::class;

    protected string $label = 'Loyalty account';

    /** @var array<int, string> */
    protected array $searchable = ['name', 'account_no'];

    /** @var array<int, string> */
    protected array $orderBy = ['name'];

    protected bool $supportsActiveFilter = true;

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('party_profile_id')) {
            $query->where('party_profile_id', (int) $request->input('party_profile_id'));
        }

        if ($request->filled('tier')) {
            $query->where('tier', (string) $request->input('tier'));
        }
    }

    /**
     * Create an account with a server-allocated number; points are ledger-owned
     * and never accepted from the client.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate($this->rules());

        $account = $this->service->createAccount($validated);

        return $this->respond($account, 201, 'Loyalty account created successfully');
    }

    /**
     * The append-only points ledger for an account, newest first.
     */
    public function entries(Request $request, string $id): JsonResponse
    {
        $account = LoyaltyAccount::query()->findOrFail($id);

        $perPage = min(200, max(1, (int) $request->input('per_page', 20)));

        $entries = LoyaltyEntry::query()
            ->where('loyalty_account_id', (int) $account->id)
            ->orderByDesc('id')
            ->paginate($perPage);

        return LoyaltyEntryResource::collection($entries)->response();
    }

    /**
     * Redeem a reward against the account's points balance.
     */
    public function redeem(Request $request, string $id): JsonResponse
    {
        $account = LoyaltyAccount::query()->findOrFail($id);

        $validated = $request->validate([
            'loyalty_reward_id' => ['required', 'integer'],
            'sales_document_id' => ['nullable', 'integer'],
        ]);

        $reward = LoyaltyReward::query()->findOrFail((int) $validated['loyalty_reward_id']);

        $redemption = $this->service->redeem(
            $account,
            $reward,
            isset($validated['sales_document_id']) ? (int) $validated['sales_document_id'] : null,
        );

        return response()->json([
            'success' => true,
            'message' => 'Reward redeemed successfully',
            'data' => (new LoyaltyRedemptionResource($redemption))->resolve(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'party_profile_id' => ['nullable', 'integer'],
            'name' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ];
    }
}
