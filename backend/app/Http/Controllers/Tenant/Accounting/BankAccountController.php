<?php

namespace App\Http\Controllers\Tenant\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\Accounting\StoreBankAccountRequest;
use App\Http\Requests\Tenant\Accounting\UpdateBankAccountRequest;
use App\Http\Resources\BankAccountResource;
use Ibiz\Modules\Accounting\Models\Account;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Log;

/**
 * Bank accounts for a tenant-shared ledger account. A ledger account may hold
 * many bank accounts; they live in the tenant database behind the account's
 * polymorphic `bankable` relation. Bank accounts are never hard-deleted — the
 * model guards deletion, so the UI deactivates instead.
 */
class BankAccountController extends Controller
{
    /**
     * List the account's bank accounts (default first).
     */
    public function index(string $account): AnonymousResourceCollection
    {
        $model = Account::findOrFail($account);

        return BankAccountResource::collection(
            $model->bankAccounts()
                ->orderByDesc('is_default')
                ->orderBy('bank_name')
                ->get()
        );
    }

    /**
     * Add a bank account to the ledger account.
     */
    public function store(StoreBankAccountRequest $request, string $account): JsonResponse
    {
        $model = Account::findOrFail($account);

        try {
            $data = $request->validated();

            if (! empty($data['is_default'])) {
                $model->bankAccounts()->update(['is_default' => false]);
            }

            $bank = $model->bankAccounts()->create($data);

            return response()->json([
                'success' => true,
                'message' => 'Bank account created',
                'data' => new BankAccountResource($bank),
            ], 201);
        } catch (\Throwable $e) {
            Log::error('Failed to create bank account', [
                'account_id' => $account,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to create the bank account. Please try again.',
            ], 500);
        }
    }

    /**
     * Update a bank account (details, activation, default flag).
     */
    public function update(UpdateBankAccountRequest $request, string $account, string $bankAccount): JsonResponse
    {
        $model = Account::findOrFail($account);
        $bank = $model->bankAccounts()->findOrFail($bankAccount);

        try {
            $data = $request->validated();

            if (! empty($data['is_default'])) {
                $model->bankAccounts()->whereKeyNot($bank->id)->update(['is_default' => false]);
            }

            $bank->update($data);

            return response()->json([
                'success' => true,
                'message' => 'Bank account updated',
                'data' => new BankAccountResource($bank),
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to update bank account', [
                'account_id' => $account,
                'bank_account_id' => $bankAccount,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to update the bank account. Please try again.',
            ], 500);
        }
    }
}
