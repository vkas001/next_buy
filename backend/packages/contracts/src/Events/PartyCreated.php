<?php

declare(strict_types=1);

namespace Ibiz\Contracts\Events;

/**
 * Dispatched when a party (customer / supplier / lead) is created (Plan 8.3).
 *
 * The shell broadcasts this event; any installed module can subscribe
 * via `Event::listen(PartyCreated::class, ...)` in its ServiceProvider.
 */
final readonly class PartyCreated
{
    /**
     * @param  int|string  $partyId  Primary key of the party_profile row
     * @param  string  $companyId  Company the party belongs to
     * @param  string  $partyType  'customer', 'supplier', 'both', or 'lead'
     * @param  array<string, mixed>  $data  Optional payload (name, contact, etc.)
     */
    public function __construct(
        public int|string $partyId,
        public string $companyId,
        public string $partyType,
        public array $data = [],
    ) {}

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return [
            'event' => 'party.created',
            'party_id' => $this->partyId,
            'company_id' => $this->companyId,
            'party_type' => $this->partyType,
            'data' => $this->data,
        ];
    }
}
