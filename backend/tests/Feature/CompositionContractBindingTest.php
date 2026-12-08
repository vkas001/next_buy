<?php

declare(strict_types=1);

namespace Tests\Feature;

use Ibiz\Contracts\Interfaces\PostTransaction;
use Ibiz\Contracts\Interfaces\RegisterDocument;
use Ibiz\Contracts\Interfaces\ReserveStock;
use Ibiz\Contracts\Interfaces\ResolveParty;
use Tests\TestCase;

/**
 * Composition contract bindings (F3 follow-through). Each core module binds
 * its capability interface in the container so verticals/packs can resolve it.
 */
class CompositionContractBindingTest extends TestCase
{
    public function test_every_composition_contract_is_bound(): void
    {
        $contracts = [
            ReserveStock::class,
            ResolveParty::class,
            RegisterDocument::class,
            PostTransaction::class,
        ];

        foreach ($contracts as $contract) {
            $this->assertTrue(app()->bound($contract), "{$contract} is not bound");
            $this->assertInstanceOf($contract, app($contract));
        }
    }
}
