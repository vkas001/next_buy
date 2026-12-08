<?php

declare(strict_types=1);

namespace Ibiz\Modules\GamingZone\Http\Controllers;

use App\Http\Controllers\ModuleCrudController;
use Ibiz\Modules\GamingZone\Http\Resources\GzMemberResource;
use Ibiz\Modules\GamingZone\Models\GzMember;
use Ibiz\Modules\GamingZone\Services\GamingZoneService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GzMemberController extends ModuleCrudController
{
    public function __construct(private readonly GamingZoneService $service) {}

    protected string $model = GzMember::class;

    protected string $resource = GzMemberResource::class;

    protected string $label = 'Member';

    /** @var array<int, string> */
    protected array $searchable = ['name', 'membership_no'];

    /** @var array<int, string> */
    protected array $orderBy = ['name'];

    protected bool $supportsActiveFilter = true;

    protected function applyFilters(Request $request, Builder $query): void
    {
        if ($request->filled('party_profile_id')) {
            $query->where('party_profile_id', (int) $request->input('party_profile_id'));
        }
    }

    /**
     * Add to a member's prepaid balance. Balance is never set directly.
     */
    public function topUp(Request $request, string $id): JsonResponse
    {
        $member = GzMember::query()->findOrFail($id);

        $validated = $request->validate([
            'amount_minor' => ['required', 'integer', 'min:1'],
        ]);

        $member = $this->service->topUp($member, (int) $validated['amount_minor']);

        return response()->json([
            'success' => true,
            'message' => 'Member balance topped up successfully',
            'data' => (new GzMemberResource($member))->resolve(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(?int $id = null): array
    {
        return [
            'party_profile_id' => ['nullable', 'integer'],
            'membership_no' => ['required', 'string', 'max:60', Rule::unique(GzMember::class, 'membership_no')->ignore($id)],
            'name' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ];
    }
}
