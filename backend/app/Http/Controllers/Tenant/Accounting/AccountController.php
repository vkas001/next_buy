<?php

namespace App\Http\Controllers\Tenant\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\Accounting\StoreAccountRequest;
use App\Http\Requests\Tenant\Accounting\UpdateAccountRequest;
use App\Http\Resources\AccountResource;
use App\Services\Accounting\AccountTransactionService;
use Ibiz\Modules\Accounting\Models\Account;
use Ibiz\Modules\Accounting\Models\CompanyAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Log;

class AccountController extends Controller
{
    /**
     * List accounts for the tenant (shared chart of accounts).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Account::query()->with($this->listRelations());

        if ($request->has('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('name', 'like', '%'.$request->search.'%')
                    ->orWhere('code', 'like', '%'.$request->search.'%')
                    ->orWhere('alias', 'like', '%'.$request->search.'%')
                    ->orWhere('print_name', 'like', '%'.$request->search.'%')
                    ->orWhere('tax_number', 'like', '%'.$request->search.'%')
                    ->orWhere('tin_number', 'like', '%'.$request->search.'%')
                    ->orWhere('notes', 'like', '%'.$request->search.'%');
            });
        }

        if ($request->has('account_group_id')) {
            $query->where('account_group_id', $request->account_group_id);
        }

        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        $perPage = $request->integer('per_page', 20);
        $accounts = $query->orderBy('name')->paginate($perPage);

        return AccountResource::collection($accounts);
    }

    /**
     * Store a new account (ledger) under a tenant-shared chart of accounts.
     */
    public function store(StoreAccountRequest $request): JsonResponse
    {
        try {
            $validated = $request->validated();

            $account = Account::create($validated);

            $this->syncCompanyBridge($account);

            $account->load($this->listRelations());

            return response()->json([
                'success' => true,
                'message' => 'Account created',
                'data' => new AccountResource($account),
            ], 201);
        } catch (\Throwable $e) {
            Log::error('Failed to create account', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to create the account. Please try again.',
            ], 500);
        }
    }

    /**
     * Show a specific account.
     */
    public function show(string $id): AccountResource
    {
        $account = Account::with($this->listRelations())->findOrFail($id);

        return new AccountResource($account);
    }

    /**
     * Per-company transaction lines for the account, fanned out across every
     * active company of the tenant (the account itself is tenant-shared).
     */
    public function transactions(string $id, AccountTransactionService $service): JsonResponse
    {
        $account = Account::findOrFail($id);

        try {
            return response()->json([
                'success' => true,
                'data' => $service->forAccount($account),
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to load account transactions', ['account_id' => $id, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to load account transactions. Please try again.',
            ], 500);
        }
    }

    /**
     * Update an account.
     */
    public function update(UpdateAccountRequest $request, string $id): JsonResponse
    {
        $account = Account::findOrFail($id);

        try {
            $validated = $request->validated();

            $account->update($validated);

            $this->syncCompanyBridge($account);

            $account->load($this->listRelations());

            return response()->json([
                'success' => true,
                'message' => 'Account updated',
                'data' => new AccountResource($account),
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to update account', ['account_id' => $id, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to update the account. Please try again.',
            ], 500);
        }
    }

    /**
     * Delete an account.
     */
    public function destroy(string $id): JsonResponse
    {
        $account = Account::findOrFail($id);

        if ($account->is_system) {
            return response()->json([
                'success' => false,
                'message' => 'System accounts cannot be deleted.',
            ], 409);
        }

        // Posted voucher lines live in the company DB, so they can only be
        // checked when a company context is active. A company_accounts bridge
        // on its own does not block deletion (it is cleaned up below).
        if (config('tenant.company_id') !== null && $account->voucherDetails()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete an account that has posted vouchers.',
            ], 409);
        }

        try {
            $account->delete();

            return response()->json([
                'success' => true,
                'message' => 'Account deleted',
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to delete account', ['account_id' => $id, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to delete the account. Please try again.',
            ], 500);
        }
    }

    /**
     * Relations to eager-load. `companyAccounts` lives in a per-company
     * database, so it may only be loaded when a company context is active —
     * otherwise the relation would resolve against the tenant connection and
     * fail. Per-company balances are only meaningful within a company anyway.
     *
     * @return array<int, string|array<string>>
     */
    private function listRelations(): array
    {
        $relations = ['accountGroup', 'bankAccounts'];

        if (config('tenant.company_id') !== null) {
            $relations[] = 'companyAccounts.balances';
        }

        return $relations;
    }

    /**
     * Ensure the account is bridged into the active company so it can be
     * posted against. Opening balances are NOT written here — they are
     * company-scoped and managed per company, not from the tenant-shared
     * account form.
     */
    private function syncCompanyBridge(Account $account): void
    {
        $companyId = config('tenant.company_id');
        if (! $companyId) {
            return;
        }

        CompanyAccount::updateOrCreate(
            ['account_id' => $account->id],
            ['is_active' => true]
        );
    }
}
