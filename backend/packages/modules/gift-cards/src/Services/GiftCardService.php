<?php

declare(strict_types=1);

namespace Ibiz\Modules\GiftCards\Services;

use Ibiz\Contracts\Interfaces\PostTransaction;
use Ibiz\Modules\GiftCards\Models\GiftCard;
use Ibiz\Modules\GiftCards\Models\GiftCardTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Gift-card engine: issuance, reload, redemption and expiry over an append-only
 * movement ledger. Every write runs inside a `company`-connection transaction
 * with the card row locked, and every movement reaches the shared ledger through
 * the {@see PostTransaction} kernel (no parallel ledger).
 *
 * Money is integer minor units (R58/R59). The gift-card liability is the
 * existing `ADVANCE_FROM_CUSTOMERS` account:
 *  - issue / reload  → DR `CASH` (or DR `SALES_RETURN` for store credit from a
 *    return) / CR gift-card liability
 *  - redeem          → DR gift-card liability / CR `SUNDRY_DEBTORS` (tender
 *    settling a customer receivable)
 *  - expire          → DR gift-card liability / CR breakage income
 *
 * `gift_cards.balance_minor` is the running projection of the card's
 * `gift_card_transactions` rows.
 */
class GiftCardService
{
    /** Existing chart account: "Advance from Customers" — the gift-card liability. */
    private const LIABILITY_ACCOUNT = 'ADVANCE_FROM_CUSTOMERS';

    private const CASH_ACCOUNT = 'CASH';

    private const RECEIVABLE_ACCOUNT = 'SUNDRY_DEBTORS';

    /** Existing chart account: "Sales Return Account" — offset for store credit from a return. */
    private const SALES_RETURN_ACCOUNT = 'SALES_RETURN';

    /**
     * Breakage income account. There is no dedicated "other income" account in
     * the platform chart yet, so released gift-card liability credits the Sales
     * account — see the module report / retail plan follow-up.
     */
    private const BREAKAGE_ACCOUNT = 'SALES';

    public const OFFSET_CASH = 'cash';

    public const OFFSET_SALES_RETURN = 'sales_return';

    public function __construct(
        private readonly PostTransaction $ledger,
    ) {}

    /**
     * Issue a new card, optionally with an opening balance. A store credit
     * issued from a return uses the `sales_return` offset so the same ledger
     * carries it (DR `SALES_RETURN` / CR liability) instead of cash.
     *
     * @param  array<string, mixed>  $data
     */
    public function issue(array $data): GiftCard
    {
        return DB::connection('company')->transaction(function () use ($data): GiftCard {
            $type = (string) ($data['type'] ?? GiftCard::TYPE_GIFT_CARD);
            $offset = (string) ($data['offset'] ?? self::OFFSET_CASH);
            $initial = (int) ($data['initial_minor'] ?? 0);

            if ($initial < 0) {
                throw ValidationException::withMessages([
                    'initial_minor' => ['The opening balance cannot be negative.'],
                ]);
            }

            if (! in_array($offset, [self::OFFSET_CASH, self::OFFSET_SALES_RETURN], true)) {
                throw ValidationException::withMessages([
                    'offset' => ['The offset must be cash or sales_return.'],
                ]);
            }

            if ($offset === self::OFFSET_SALES_RETURN && $type !== GiftCard::TYPE_STORE_CREDIT) {
                throw ValidationException::withMessages([
                    'offset' => ['Only store credit can be issued against a sales return.'],
                ]);
            }

            $card = new GiftCard;
            $card->fill([
                'card_no' => $data['card_no'] ?? null,
                'party_profile_id' => $data['party_profile_id'] ?? null,
                'type' => $type,
                'balance_minor' => 0,
                'expires_on' => $data['expires_on'] ?? null,
                'is_active' => true,
                'note' => $data['note'] ?? null,
            ]);
            $card->card_no = ($card->card_no !== null && $card->card_no !== '')
                ? $card->card_no
                : $this->nextCardNo();
            $card->save();

            if ($initial > 0) {
                $debit = $offset === self::OFFSET_SALES_RETURN ? self::SALES_RETURN_ACCOUNT : self::CASH_ACCOUNT;

                $this->record(
                    $card,
                    GiftCardTransaction::TYPE_ISSUE,
                    $initial,
                    [
                        ['account' => $debit, 'type' => 'D', 'amount' => $initial, 'narration' => 'Gift card issued'],
                        ['account' => self::LIABILITY_ACCOUNT, 'type' => 'C', 'amount' => $initial, 'narration' => 'Gift card liability'],
                    ],
                    "Card {$card->card_no} issued",
                );
            }

            return $card->refresh();
        });
    }

    /**
     * Add value to an existing card (DR cash / CR gift-card liability).
     */
    public function reload(GiftCard $card, int $amountMinor): GiftCard
    {
        $this->assertPositive($amountMinor, 'amount_minor');

        if (! $card->is_active) {
            throw ValidationException::withMessages([
                'gift_card_id' => ['The gift card is inactive.'],
            ]);
        }

        if ($card->isExpired()) {
            throw ValidationException::withMessages([
                'gift_card_id' => ['The gift card has expired and cannot be reloaded.'],
            ]);
        }

        return DB::connection('company')->transaction(function () use ($card, $amountMinor): GiftCard {
            $this->record(
                $card,
                GiftCardTransaction::TYPE_RELOAD,
                $amountMinor,
                [
                    ['account' => self::CASH_ACCOUNT, 'type' => 'D', 'amount' => $amountMinor, 'narration' => 'Gift card reload'],
                    ['account' => self::LIABILITY_ACCOUNT, 'type' => 'C', 'amount' => $amountMinor, 'narration' => 'Gift card liability'],
                ],
                "Card {$card->card_no} reloaded",
            );

            return $card->refresh();
        });
    }

    /**
     * Redeem value from a card as a tender (DR gift-card liability / CR
     * receivable). Rejects an inactive/expired card or an amount above the
     * available balance.
     */
    public function redeem(GiftCard $card, int $amountMinor, ?string $reference = null): GiftCard
    {
        $this->assertPositive($amountMinor, 'amount_minor');

        if (! $card->is_active) {
            throw ValidationException::withMessages([
                'gift_card_id' => ['The gift card is inactive.'],
            ]);
        }

        if ($card->isExpired()) {
            throw ValidationException::withMessages([
                'gift_card_id' => ['The gift card has expired.'],
            ]);
        }

        if ((int) $card->balance_minor < $amountMinor) {
            throw ValidationException::withMessages([
                'amount_minor' => ['The gift card has insufficient balance for this redemption.'],
            ]);
        }

        return DB::connection('company')->transaction(function () use ($card, $amountMinor, $reference): GiftCard {
            $this->record(
                $card,
                GiftCardTransaction::TYPE_REDEEM,
                -$amountMinor,
                [
                    ['account' => self::LIABILITY_ACCOUNT, 'type' => 'D', 'amount' => $amountMinor, 'narration' => 'Gift card redeemed'],
                    ['account' => self::RECEIVABLE_ACCOUNT, 'type' => 'C', 'amount' => $amountMinor, 'narration' => 'Gift card tender'],
                ],
                "Card {$card->card_no} redeemed",
                $reference,
            );

            return $card->refresh();
        });
    }

    /**
     * Expire a card: release the remaining liability (DR gift-card liability /
     * CR breakage income), zero the balance and deactivate it. A zero-balance
     * card is simply deactivated.
     */
    public function expire(GiftCard $card): GiftCard
    {
        if (! $card->is_active) {
            throw ValidationException::withMessages([
                'gift_card_id' => ['The gift card is already inactive.'],
            ]);
        }

        return DB::connection('company')->transaction(function () use ($card): GiftCard {
            $remaining = (int) $card->balance_minor;

            if ($remaining > 0) {
                $this->record(
                    $card,
                    GiftCardTransaction::TYPE_EXPIRE,
                    -$remaining,
                    [
                        ['account' => self::LIABILITY_ACCOUNT, 'type' => 'D', 'amount' => $remaining, 'narration' => 'Gift card expired'],
                        ['account' => self::BREAKAGE_ACCOUNT, 'type' => 'C', 'amount' => $remaining, 'narration' => 'Gift card breakage'],
                    ],
                    "Card {$card->card_no} expired",
                );
            } else {
                $card->balance_minor = 0;
            }

            $card->is_active = false;
            $card->save();

            return $card->refresh();
        });
    }

    /**
     * Apply a signed movement to the locked card, append the ledger row, and
     * post its voucher through the kernel.
     *
     * @param  array<int, array{account: string, type: string, amount: int, narration?: string}>  $entries
     */
    private function record(
        GiftCard $card,
        string $type,
        int $signedAmountMinor,
        array $entries,
        string $narration,
        ?string $reference = null,
    ): void {
        $locked = GiftCard::query()->whereKey($card->getKey())->lockForUpdate()->firstOrFail();

        $locked->balance_minor = (int) $locked->balance_minor + $signedAmountMinor;
        $locked->save();

        $transaction = GiftCardTransaction::query()->create([
            'gift_card_id' => (int) $locked->id,
            'type' => $type,
            'amount_minor' => abs($signedAmountMinor),
            'balance_after_minor' => (int) $locked->balance_minor,
            'reference' => $reference,
            'narration' => $narration,
        ]);

        $this->ledger->post(
            $this->sourceType($type),
            (int) $transaction->id,
            $this->companyId(),
            $entries,
        );
    }

    private function sourceType(string $type): string
    {
        return match ($type) {
            GiftCardTransaction::TYPE_ISSUE => 'gc_issue',
            GiftCardTransaction::TYPE_RELOAD => 'gc_reload',
            GiftCardTransaction::TYPE_REDEEM => 'gc_redeem',
            GiftCardTransaction::TYPE_EXPIRE => 'gc_expire',
            default => 'gc_'.$type,
        };
    }

    private function assertPositive(int $amountMinor, string $field): void
    {
        if ($amountMinor <= 0) {
            throw ValidationException::withMessages([
                $field => ['The amount must be greater than zero.'],
            ]);
        }
    }

    private function companyId(): string
    {
        return (string) (config('tenant.company_id') ?? '');
    }

    /**
     * Sequential per-company card number: `GC-00001`, retried until unique.
     */
    private function nextCardNo(): string
    {
        $sequence = GiftCard::withTrashed()->count();

        do {
            $sequence++;
            $candidate = 'GC-'.str_pad((string) $sequence, 5, '0', STR_PAD_LEFT);
        } while (GiftCard::withTrashed()->where('card_no', $candidate)->exists());

        return $candidate;
    }
}
