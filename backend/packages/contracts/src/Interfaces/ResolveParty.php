<?php

declare(strict_types=1);

namespace Ibiz\Contracts\Interfaces;

use Ibiz\Contracts\DataTransferObjects\PartyDto;

/**
 * Composition seam: resolve (or create) a party (customer/supplier/subject)
 * for a company.
 *
 * Implemented by the parties module and consumed by verticals (e.g. a school
 * student → a party) so a single party registry backs every vertical.
 */
interface ResolveParty
{
    /**
     * @param  string  $companyId  Active company id
     * @param  string  $partyType  'customer' | 'supplier' | 'both' | 'lead'
     * @param  array<string, mixed>  $attributes  Party attributes (name, pan, …)
     */
    public function resolve(string $companyId, string $partyType, array $attributes = []): PartyDto;
}
