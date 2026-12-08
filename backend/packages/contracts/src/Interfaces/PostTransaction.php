<?php

declare(strict_types=1);

namespace Ibiz\Contracts\Interfaces;

use Ibiz\Contracts\DataTransferObjects\TransactionDto;

/**
 * Composition seam: post a balanced double-entry transaction to the ledger.
 *
 * Implemented by the accounting module and consumed by verticals so their
 * financial effects reach the shared ledger. Entries are integer minor units;
 * the implementation MUST reject an unbalanced posting.
 */
interface PostTransaction
{
    /**
     * @param  string  $referenceType  Origin record type (e.g. 'school_fee_receipt')
     * @param  int|string  $referenceId  Origin record id
     * @param  string  $companyId  Active company id
     * @param  array<int, array{account: string, type: string, amount: int, narration?: string}>  $entries
     *                                                                                                      Debit/credit lines in integer minor units; total debit must equal total credit.
     */
    public function post(string $referenceType, int|string $referenceId, string $companyId, array $entries): TransactionDto;
}
