<?php

declare(strict_types=1);

namespace Ibiz\Modules\Loyalty\Services;

use Ibiz\Contracts\Interfaces\PostTransaction;
use Ibiz\Modules\Loyalty\Models\LoyaltyAccount;
use Ibiz\Modules\Loyalty\Models\LoyaltyEntry;
use Ibiz\Modules\Loyalty\Models\LoyaltyRedemption;
use Ibiz\Modules\Loyalty\Models\LoyaltyReward;
use Ibiz\Modules\Loyalty\Support\LoyaltyTier;
use Ibiz\Modules\Parties\Models\PartyProfile;
use Ibiz\Modules\Sales\Models\SalesDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Loyalty engine: the append-only points ledger, tier derivation and reward
 * redemption. The account's `lifetime_points`/`current_points` are running
 * projections of the ledger; they are only ever changed here, inside a
 * `company`-connection transaction, with the account row locked.
 *
 * Money: points are NOT money and carry no ledger effect. A redemption grants a
 * customer credit worth `discount_minor` (integer minor units); that monetary
 * effect is posted through the shared {@see PostTransaction} kernel (no parallel
 * ledger) as DR Sales Discount / CR Advance from Customers — see the account
 * constants below.
 */
final class LoyaltyService
{
    /** Earn rate: one point per full NPR 100 of the sale total (10,000 paisa). */
    private const MINOR_UNITS_PER_POINT = 10000;

    private const SOURCE_SALES_DOCUMENT = 'sales_document';

    private const SOURCE_REDEMPTION = 'loyalty_redemption';

    /** Existing chart account: "Sales Discount Account" (code SALES_DISCOUNT). */
    private const DISCOUNT_ACCOUNT = 'SALES_DISCOUNT';

    /** Existing chart account: "Advance from Customers" (code ADVANCE_FROM_CUSTOMERS). */
    private const CUSTOMER_CREDIT_ACCOUNT = 'ADVANCE_FROM_CUSTOMERS';

    public function __construct(
        private readonly PostTransaction $ledger,
    ) {}

    /**
     * Create a loyalty account with a server-allocated account number.
     *
     * @param  array<string, mixed>  $data
     */
    public function createAccount(array $data): LoyaltyAccount
    {
        return DB::connection('company')->transaction(function () use ($data): LoyaltyAccount {
            $lifetime = (int) ($data['lifetime_points'] ?? 0);

            $account = new LoyaltyAccount;
            $account->fill([
                'party_profile_id' => $data['party_profile_id'] ?? null,
                'name' => $data['name'] ?? null,
                'tier' => LoyaltyTier::forPoints($lifetime),
                'lifetime_points' => $lifetime,
                'current_points' => (int) ($data['current_points'] ?? $lifetime),
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);
            $account->account_no = $this->nextAccountNo();
            $account->save();

            return $account;
        });
    }

    /**
     * Accrue points earned on a posted sales document. Idempotent per
     * (sales document, account): a document accrues at most once. Returns null
     * when the sale has no loyalty customer, the account is inactive, or the
     * sale is worth fewer than one point.
     */
    public function accrueForSale(SalesDocument $document): ?LoyaltyEntry
    {
        $customerAccountId = $document->customer_id;

        if ($customerAccountId === null) {
            return null;
        }

        $partyProfileId = PartyProfile::query()
            ->where('company_account_id', (int) $customerAccountId)
            ->value('id');

        if ($partyProfileId === null) {
            return null;
        }

        $account = LoyaltyAccount::query()
            ->where('party_profile_id', (int) $partyProfileId)
            ->where('is_active', true)
            ->first();

        if ($account === null) {
            return null;
        }

        $alreadyAccrued = LoyaltyEntry::query()
            ->where('loyalty_account_id', (int) $account->id)
            ->where('source_type', self::SOURCE_SALES_DOCUMENT)
            ->where('source_id', (int) $document->id)
            ->exists();

        if ($alreadyAccrued) {
            return null;
        }

        $points = intdiv((int) $document->total_amount, self::MINOR_UNITS_PER_POINT);

        if ($points <= 0) {
            return null;
        }

        $number = (string) ($document->document_number ?? $document->id);

        return $this->accrue($account, $points, self::SOURCE_SALES_DOCUMENT, (int) $document->id, 'Points earned on sale '.$number);
    }

    /**
     * Append a points movement to the ledger and refresh the account projections.
     */
    public function accrue(
        LoyaltyAccount $account,
        int $points,
        string $sourceType,
        int|string|null $sourceId = null,
        ?string $narration = null,
        string $type = LoyaltyEntry::TYPE_ACCRUAL,
    ): LoyaltyEntry {
        return DB::connection('company')->transaction(function () use ($account, $points, $sourceType, $sourceId, $narration, $type): LoyaltyEntry {
            $locked = LoyaltyAccount::query()->whereKey($account->getKey())->lockForUpdate()->firstOrFail();

            $locked->lifetime_points = (int) $locked->lifetime_points + max(0, $points);
            $locked->current_points = (int) $locked->current_points + $points;
            $locked->tier = LoyaltyTier::forPoints((int) $locked->lifetime_points);
            $locked->save();

            return LoyaltyEntry::query()->create([
                'loyalty_account_id' => (int) $locked->id,
                'type' => $type,
                'points' => $points,
                'points_after' => (int) $locked->current_points,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'narration' => $narration,
            ]);
        });
    }

    /**
     * Redeem a reward: debit the points balance, record the redemption and post
     * its monetary value (customer credit) through the shared ledger kernel.
     */
    public function redeem(LoyaltyAccount $account, LoyaltyReward $reward, ?int $salesDocumentId = null): LoyaltyRedemption
    {
        return DB::connection('company')->transaction(function () use ($account, $reward, $salesDocumentId): LoyaltyRedemption {
            $locked = LoyaltyAccount::query()->whereKey($account->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->is_active) {
                throw ValidationException::withMessages([
                    'loyalty_account_id' => ['The loyalty account is inactive.'],
                ]);
            }

            if (! $reward->is_active) {
                throw ValidationException::withMessages([
                    'loyalty_reward_id' => ['The selected reward is inactive.'],
                ]);
            }

            $cost = (int) $reward->points_cost;

            if ($cost <= 0) {
                throw ValidationException::withMessages([
                    'loyalty_reward_id' => ['The reward must cost at least one point.'],
                ]);
            }

            if ((int) $locked->current_points < $cost) {
                throw ValidationException::withMessages([
                    'points' => ['Insufficient points balance for this reward.'],
                ]);
            }

            $locked->current_points = (int) $locked->current_points - $cost;
            $locked->save();

            LoyaltyEntry::query()->create([
                'loyalty_account_id' => (int) $locked->id,
                'type' => LoyaltyEntry::TYPE_REDEMPTION,
                'points' => -$cost,
                'points_after' => (int) $locked->current_points,
                'source_type' => self::SOURCE_REDEMPTION,
                'source_id' => null,
                'narration' => 'Redeemed reward '.$reward->name,
            ]);

            $redemption = LoyaltyRedemption::query()->create([
                'loyalty_account_id' => (int) $locked->id,
                'loyalty_reward_id' => (int) $reward->id,
                'points_spent' => $cost,
                'discount_minor' => (int) $reward->discount_minor,
                'sales_document_id' => $salesDocumentId,
                'status' => LoyaltyRedemption::STATUS_POSTED,
            ]);

            $discount = (int) $reward->discount_minor;

            if ($discount > 0) {
                $transaction = $this->ledger->post(
                    self::SOURCE_REDEMPTION,
                    (int) $redemption->id,
                    $this->companyId(),
                    [
                        ['account' => self::DISCOUNT_ACCOUNT, 'type' => 'D', 'amount' => $discount, 'narration' => 'Loyalty reward redemption'],
                        ['account' => self::CUSTOMER_CREDIT_ACCOUNT, 'type' => 'C', 'amount' => $discount, 'narration' => 'Customer loyalty credit'],
                    ],
                );

                if (isset($transaction->amounts['voucher_id'])) {
                    $redemption->forceFill(['voucher_id' => (int) $transaction->amounts['voucher_id']])->save();
                }
            }

            return $redemption->refresh();
        });
    }

    private function companyId(): string
    {
        return (string) (config('tenant.company_id') ?? '');
    }

    /**
     * Sequential per-company account number: `L-00001`.
     */
    private function nextAccountNo(): string
    {
        $sequence = LoyaltyAccount::withTrashed()->count();

        do {
            $sequence++;
            $candidate = 'L-'.str_pad((string) $sequence, 5, '0', STR_PAD_LEFT);
        } while (LoyaltyAccount::withTrashed()->where('account_no', $candidate)->exists());

        return $candidate;
    }
}
