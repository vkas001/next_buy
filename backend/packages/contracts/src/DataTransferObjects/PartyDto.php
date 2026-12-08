<?php

declare(strict_types=1);

namespace Ibiz\Contracts\DataTransferObjects;

use Ibiz\Contracts\Events\PartyCreated;

/**
 * A party reference passed across module boundaries.
 *
 * Parties are owned by the parties module. Other modules reference the party
 * by {@see $partyId} (symbolic, no FK) and may need the type + a small slice
 * of profile data. Carried in {@see PartyCreated}.
 */
final readonly class PartyDto
{
    public function __construct(
        public int|string $partyId,
        public string $companyId,
        public string $partyType,
        public array $data = [],
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'party_id' => $this->partyId,
            'company_id' => $this->companyId,
            'party_type' => $this->partyType,
            'data' => $this->data,
        ];
    }

    /** @param array<string, mixed> $payload */
    public static function fromArray(array $payload): self
    {
        return new self(
            partyId: $payload['party_id'],
            companyId: (string) ($payload['company_id'] ?? ''),
            partyType: (string) ($payload['party_type'] ?? ''),
            data: (array) ($payload['data'] ?? []),
        );
    }
}
