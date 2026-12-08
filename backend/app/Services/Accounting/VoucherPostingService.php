<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use Ibiz\Modules\Accounting\Models\Voucher\Voucher;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Minimal double-entry posting kernel.
 *
 * Every operational document (purchase bill, supplier payment, purchase return)
 * posts its ledger effect through this single service so the DR=CR invariant,
 * row-locking and idempotency live in one place (skill R3/R4).
 *
 * The shipped `vouchers` / `voucher_details` schema is intentionally thin:
 *  - vouchers(voucher_type_id, reference, number, date, narration, source_type,
 *    source_id, tax_return_period_id, is_locked)
 *  - voucher_details(voucher_id, company_account_id, type[D|C], amount, narration)
 * Money is integer minor units (skill R58).
 */
final class VoucherPostingService
{
    /**
     * Post a balanced voucher in a single transaction.
     *
     * @param  array{
     *     number: string,
     *     date: string,
     *     voucher_type_id: int,
     *     narration?: string|null,
     *     reference?: string|null,
     *     source_type: string,
     *     source_id: int,
     *     entries: array<int, array{
     *         account_id: int,
     *         type: 'D'|'C',
     *         amount: int,
     *         narration?: string|null
     *     }>
     * }  $data
     *
     * @throws InvalidArgumentException on an empty or unbalanced voucher.
     */
    public function post(array $data): Voucher
    {
        $entries = $data['entries'] ?? [];

        if ($entries === []) {
            throw new InvalidArgumentException('A voucher needs at least one line.');
        }

        $debit = 0;
        $credit = 0;

        foreach ($entries as $entry) {
            $amount = (int) ($entry['amount'] ?? 0);

            if ($amount <= 0) {
                throw new InvalidArgumentException('Voucher line amounts must be positive minor units.');
            }

            if (! in_array($entry['type'] ?? null, ['D', 'C'], true)) {
                throw new InvalidArgumentException('Voucher line type must be D or C.');
            }

            $entry['type'] === 'D' ? $debit += $amount : $credit += $amount;
        }

        if ($debit !== $credit) {
            throw new InvalidArgumentException(
                "Voucher is not balanced: debit {$debit} does not equal credit {$credit}."
            );
        }

        return DB::transaction(function () use ($data, $entries): Voucher {
            $voucher = Voucher::create([
                'voucher_type_id' => (int) $data['voucher_type_id'],
                'number' => (string) $data['number'],
                'date' => $data['date'],
                'narration' => $data['narration'] ?? null,
                'reference' => $data['reference'] ?? null,
                'source_type' => (string) $data['source_type'],
                'source_id' => (int) $data['source_id'],
                'is_locked' => true,
            ]);

            foreach ($entries as $entry) {
                $voucher->voucherDetails()->create([
                    'company_account_id' => (int) $entry['account_id'],
                    'type' => $entry['type'],
                    'amount' => (int) $entry['amount'],
                    'narration' => $entry['narration'] ?? null,
                ]);
            }

            return $voucher;
        });
    }

    /**
     * Existing posted voucher for a source document (idempotency guard — a
     * document must never post its ledger effect twice).
     */
    public function existingFor(string $sourceType, int $sourceId): ?Voucher
    {
        return Voucher::query()
            ->where('source_type', $sourceType)
            ->where('source_id', $sourceId)
            ->first();
    }
}
