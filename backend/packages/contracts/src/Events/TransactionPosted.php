<?php

declare(strict_types=1);

namespace Ibiz\Contracts\Events;

/**
 * Dispatched when a financial or stock transaction is posted (Plan 8.3).
 *
 * The shell broadcasts this event; any installed module can subscribe
 * via `Event::listen(TransactionPosted::class, ...)` in its ServiceProvider.
 *
 * Examples:
 *  - Accounting voucher created → module='accounting', referenceType='voucher'
 *  - Stock movement recorded → module='inventory', referenceType='stock_transaction'
 */
final readonly class TransactionPosted
{
    /**
     * @param  string  $module  Module key that owns the origin record (e.g. 'accounting', 'inventory')
     * @param  string  $referenceType  Type of the origin record (e.g. 'voucher', 'stock_transaction')
     * @param  int|string  $referenceId  Primary key of the origin record
     * @param  string  $companyId  Company the transaction belongs to
     * @param  array<string, mixed>  $amounts  Financial amounts (debit/credit/total) or stock quantities
     */
    public function __construct(
        public string $module,
        public string $referenceType,
        public int|string $referenceId,
        public string $companyId,
        public array $amounts = [],
    ) {}

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return [
            'event' => 'transaction.posted',
            'module' => $this->module,
            'reference_type' => $this->referenceType,
            'reference_id' => $this->referenceId,
            'company_id' => $this->companyId,
            'amounts' => $this->amounts,
        ];
    }
}
