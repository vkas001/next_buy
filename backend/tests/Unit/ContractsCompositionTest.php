<?php

declare(strict_types=1);

namespace Tests\Unit;

use Ibiz\Contracts\Interfaces\DocumentRepositoryInterface;
use Ibiz\Contracts\Interfaces\PostTransaction;
use Ibiz\Contracts\Interfaces\RegisterDocument;
use Ibiz\Contracts\Interfaces\ReserveStock;
use Ibiz\Contracts\Interfaces\ResolveParty;
use PHPUnit\Framework\TestCase;

/**
 * The composition seam (F3): the shared capability interfaces verticals use to
 * compose the core must exist in `ibiz/contracts`.
 */
class ContractsCompositionTest extends TestCase
{
    public function test_composition_interfaces_exist(): void
    {
        $interfaces = [
            RegisterDocument::class,
            PostTransaction::class,
            ResolveParty::class,
            ReserveStock::class,
            DocumentRepositoryInterface::class,
        ];

        foreach ($interfaces as $interface) {
            $this->assertTrue(interface_exists($interface), "Missing contract interface: {$interface}");
        }
    }

    public function test_each_composition_interface_declares_its_entry_point(): void
    {
        $this->assertTrue(method_exists(RegisterDocument::class, 'register'));
        $this->assertTrue(method_exists(PostTransaction::class, 'post'));
        $this->assertTrue(method_exists(ResolveParty::class, 'resolve'));
        $this->assertTrue(method_exists(ReserveStock::class, 'reserve'));
    }
}
