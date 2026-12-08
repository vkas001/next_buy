<?php

declare(strict_types=1);

namespace Ibiz\Modules\GiftCards\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\GiftCards\Http\Resources\GiftCardResource;
use Ibiz\Modules\GiftCards\Http\Resources\GiftCardTransactionResource;
use Ibiz\Modules\GiftCards\Models\GiftCard;
use Ibiz\Modules\GiftCards\Models\GiftCardTransaction;
use Ibiz\Modules\GiftCards\Services\GiftCardService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GiftCardController extends ModuleCrudController
{
    public function __construct(private readonly GiftCardService $service) {}

    protected string $model = GiftCard::class;

    protected string $resource = GiftCardResource::class;

    protected string $label = 'Gift card';

    /** @var array<int, string> */
    protected array $searchable = ['card_no', 'note'];

    /** @var array<int, string> */
    protected array $orderBy = ['card_no'];

    protected bool $supportsActiveFilter = true;

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('type')) {
            $query->where('type', (string) $request->input('type'));
        }

        if ($request->filled('party_profile_id')) {
            $query->where('party_profile_id', (int) $request->input('party_profile_id'));
        }
    }

    /**
     * Issue a card; the opening balance is applied server-side and posted to the
     * ledger, never accepted as a raw balance.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate($this->rules());

        try {
            $card = $this->service->issue($validated);

            return $this->respond($card, 201, $this->label.' issued successfully');
        } catch (QueryException $e) {
            return $this->failQuery('create', $e);
        }
    }

    /**
     * Add value to a card.
     */
    public function reload(Request $request, string $id): JsonResponse
    {
        $card = GiftCard::query()->findOrFail($id);

        $validated = $request->validate([
            'amount_minor' => ['required', 'integer', 'min:1'],
        ]);

        $card = $this->service->reload($card, (int) $validated['amount_minor']);

        return $this->respond($card, 200, 'Gift card reloaded successfully');
    }

    /**
     * Redeem a card as a tender.
     */
    public function redeem(Request $request, string $id): JsonResponse
    {
        $card = GiftCard::query()->findOrFail($id);

        $validated = $request->validate([
            'amount_minor' => ['required', 'integer', 'min:1'],
            'reference' => ['nullable', 'string', 'max:120'],
        ]);

        $card = $this->service->redeem(
            $card,
            (int) $validated['amount_minor'],
            isset($validated['reference']) ? (string) $validated['reference'] : null,
        );

        return $this->respond($card, 200, 'Gift card redeemed successfully');
    }

    /**
     * Expire a card: release the remaining liability and deactivate it.
     */
    public function expire(string $id): JsonResponse
    {
        $card = GiftCard::query()->findOrFail($id);

        $card = $this->service->expire($card);

        return $this->respond($card, 200, 'Gift card expired successfully');
    }

    /**
     * The append-only movement ledger for a card, newest first.
     */
    public function transactions(Request $request, string $id): JsonResponse
    {
        $card = GiftCard::query()->findOrFail($id);

        $perPage = min(200, max(1, (int) $request->input('per_page', 20)));

        $rows = GiftCardTransaction::query()
            ->where('gift_card_id', (int) $card->id)
            ->orderByDesc('id')
            ->paginate($perPage);

        return GiftCardTransactionResource::collection($rows)->response();
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'card_no' => ['nullable', 'string', 'max:60', Rule::unique(GiftCard::class, 'card_no')->ignore($id)],
            'type' => ['nullable', Rule::in([GiftCard::TYPE_GIFT_CARD, GiftCard::TYPE_STORE_CREDIT])],
            'party_profile_id' => ['nullable', 'integer'],
            'initial_minor' => ['nullable', 'integer', 'min:0'],
            'offset' => ['nullable', Rule::in([GiftCardService::OFFSET_CASH, GiftCardService::OFFSET_SALES_RETURN])],
            'expires_on' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }
}
