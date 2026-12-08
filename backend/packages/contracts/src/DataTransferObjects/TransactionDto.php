<?php

declare(strict_types=1);

namespace Ibiz\Contracts\DataTransferObjects;

/**
 * A financial/stock transaction reference passed across module boundaries.
 *
 * Posted by whichever module owns the originating record (accounting vouchers,
 * inventory stock transactions). Consumers join on {@see $referenceType} +
 * {@see $referenceId} (symbolic IDs, no FK) and use {@see $amounts} to react
 * without a direct read of the owning module's tables (Plan 8.1/8.2).
 */
final readonly class TransactionDto
{
    public function __construct(
        public string $module,
        public string $referenceType,
        public int|string $referenceId,
        public string $companyId,
        public array $amounts = [],
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'module' => $this->module,
            'reference_type' => $this->referenceType,
            'reference_id' => $this->referenceId,
            'company_id' => $this->companyId,
            'amounts' => $this->amounts,
        ];
    }

    /** @param array<string, mixed> $payload */
    public static function fromArray(array $payload): self
    {
        return new self(
            module: (string) ($payload['module'] ?? ''),
            referenceType: (string) ($payload['reference_type'] ?? ''),
            referenceId: $payload['reference_id'],
            companyId: (string) ($payload['company_id'] ?? ''),
            amounts: (array) ($payload['amounts'] ?? []),
        );
    }
}
