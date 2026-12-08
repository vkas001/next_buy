<?php

declare(strict_types=1);

namespace Ibiz\Modules\Parties\Services;

use Ibiz\Contracts\DataTransferObjects\PartyDto;
use Ibiz\Contracts\Interfaces\ResolveParty;
use Ibiz\Modules\Parties\Models\PartyProfile;
use InvalidArgumentException;

/**
 * Resolves (or creates) a party for the active company. Creation requires a
 * `company_account_id` (the per-company bridge to the shared ledger account);
 * an existing party is matched by that bridge or by PAN.
 */
class PartyResolver implements ResolveParty
{
    /** @var array<int, string> */
    private const ATTRIBUTES = [
        'pan',
        'vat_number',
        'registration_number',
        'billing_address',
        'shipping_address',
        'contact_person',
        'mobile',
        'credit_limit',
        'credit_days',
        'opening_due',
        'price_level',
        'attributes',
        'tax_exempt',
        'is_active',
    ];

    public function resolve(string $companyId, string $partyType, array $attributes = []): PartyDto
    {
        $companyAccountId = $attributes['company_account_id'] ?? null;
        $pan = $attributes['pan'] ?? null;

        $party = null;

        if ($companyAccountId !== null) {
            $party = PartyProfile::query()->where('company_account_id', (int) $companyAccountId)->first();
        }

        if ($party === null && is_string($pan) && $pan !== '') {
            $party = PartyProfile::query()->where('pan', $pan)->first();
        }

        if ($party === null) {
            if ($companyAccountId === null) {
                throw new InvalidArgumentException(
                    'ResolveParty requires a company_account_id to create a new party.'
                );
            }

            $party = PartyProfile::query()->create(array_merge(
                array_intersect_key($attributes, array_flip(self::ATTRIBUTES)),
                [
                    'company_account_id' => (int) $companyAccountId,
                    'party_type' => $partyType,
                    'is_customer' => in_array($partyType, ['customer', 'both'], true),
                    'is_supplier' => in_array($partyType, ['supplier', 'both'], true),
                ],
            ));
        }

        return new PartyDto(
            partyId: (int) $party->getKey(),
            companyId: $companyId,
            partyType: (string) ($party->party_type ?? $partyType),
            data: [
                'company_account_id' => $party->company_account_id,
                'pan' => $party->pan,
            ],
        );
    }
}
