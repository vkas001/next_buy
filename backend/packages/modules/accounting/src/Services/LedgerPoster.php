<?php

declare(strict_types=1);

namespace Ibiz\Modules\Accounting\Services;

use App\Services\Accounting\VoucherPostingService;
use Ibiz\Contracts\DataTransferObjects\TransactionDto;
use Ibiz\Contracts\Interfaces\PostTransaction;
use Ibiz\Modules\Accounting\Models\CompanyAccount;
use Ibiz\Modules\Accounting\Models\Voucher\Voucher;
use Ibiz\Modules\Accounting\Models\Voucher\VoucherType;
use InvalidArgumentException;

/**
 * Composition adapter: posts a balanced double-entry transaction to the ledger
 * through the shared {@see VoucherPostingService} kernel.
 *
 * Entries are integer minor units. Balance/shape are validated BEFORE any DB
 * access so an unbalanced or malformed posting fails fast (and is unit-testable
 * without a database). Idempotent per `(reference_type, reference_id)`.
 */
final class LedgerPoster implements PostTransaction
{
    public function __construct(
        private readonly VoucherPostingService $posting,
    ) {}

    public function post(string $referenceType, int|string $referenceId, string $companyId, array $entries): TransactionDto
    {
        $lines = $this->validatedLines($entries);

        $englishId = (int) $referenceId;

        $existing = $this->posting->existingFor($referenceType, $englishId);
        if ($existing !== null) {
            return $this->toDto($existing, $referenceType, $referenceId, $companyId);
        }

        $resolved = [];
        foreach ($lines as $line) {
            $companyAccountId = $this->resolveCompanyAccount($line['account']);

            if ($companyAccountId === null) {
                throw new InvalidArgumentException("Unknown ledger account [{$line['account']}].");
            }

            $resolved[] = [
                'account_id' => $companyAccountId,
                'type' => $line['type'],
                'amount' => $line['amount'],
                'narration' => $line['narration'],
            ];
        }

        $voucher = $this->posting->post([
            'voucher_type_id' => (int) $this->journalVoucherType()->id,
            'number' => $this->voucherNumber($referenceType, $englishId),
            'date' => now()->toDateString(),
            'source_type' => $referenceType,
            'source_id' => $englishId,
            'entries' => $resolved,
        ]);

        return $this->toDto($voucher, $referenceType, $referenceId, $companyId);
    }

    /**
     * @param  array<int, array<string, mixed>>  $entries
     * @return array<int, array{account: mixed, type: string, amount: int, narration: string|null}>
     */
    private function validatedLines(array $entries): array
    {
        if ($entries === []) {
            throw new InvalidArgumentException('A transaction needs at least one entry.');
        }

        $debit = 0;
        $credit = 0;
        $lines = [];

        foreach ($entries as $entry) {
            $type = (string) ($entry['type'] ?? '');
            $amount = (int) ($entry['amount'] ?? 0);
            $account = $entry['account'] ?? null;

            if (! in_array($type, ['D', 'C'], true)) {
                throw new InvalidArgumentException("Entry type must be D or C, got [{$type}].");
            }

            if ($amount <= 0) {
                throw new InvalidArgumentException('Entry amounts must be positive minor units.');
            }

            if ($account === null || $account === '') {
                throw new InvalidArgumentException('Each entry needs an account.');
            }

            $type === 'D' ? $debit += $amount : $credit += $amount;

            $lines[] = [
                'account' => $account,
                'type' => $type,
                'amount' => $amount,
                'narration' => $entry['narration'] ?? null,
            ];
        }

        if ($debit !== $credit) {
            throw new InvalidArgumentException("Unbalanced posting: debit {$debit} does not equal credit {$credit}.");
        }

        return $lines;
    }

    /**
     * Resolve a ledger account reference to a per-company account id. Accepts a
     * company-account id, a tenant account id, or an alias/code.
     */
    private function resolveCompanyAccount(mixed $value): ?int
    {
        if (is_numeric($value)) {
            $id = (int) $value;

            if (CompanyAccount::query()->whereKey($id)->exists()) {
                return $id;
            }

            $bridge = CompanyAccount::query()->where('account_id', $id)->value('id');

            return $bridge !== null ? (int) $bridge : null;
        }

        $hint = (string) $value;

        return CompanyAccount::query()
            ->where(fn ($query) => $query->where('alias', $hint)->orWhere('code', $hint))
            ->value('id');
    }

    private function journalVoucherType(): VoucherType
    {
        return VoucherType::query()
            ->where(fn ($query) => $query->where('code', 'JV')->orWhere('name', 'Journal Voucher'))
            ->first()
            ?? VoucherType::query()->firstOrCreate(['code' => 'JV'], [
                'name' => 'Journal Voucher',
                'affects_inventory' => 'no',
                'affects_accounting' => 'yes',
                'is_active' => true,
            ]);
    }

    private function voucherNumber(string $referenceType, int $referenceId): string
    {
        $prefix = strtoupper((string) preg_replace('/[^A-Za-z0-9]+/', '', $referenceType));

        return substr('JV-'.$prefix.'-'.$referenceId, 0, 50);
    }

    private function toDto(Voucher $voucher, string $referenceType, int|string $referenceId, string $companyId): TransactionDto
    {
        return new TransactionDto(
            module: 'accounting',
            referenceType: $referenceType,
            referenceId: $referenceId,
            companyId: $companyId,
            amounts: [
                'voucher_id' => (int) $voucher->id,
                'number' => (string) $voucher->number,
            ],
        );
    }
}
