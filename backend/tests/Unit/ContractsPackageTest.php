<?php

namespace Tests\Unit;

use Ibiz\Contracts\DataTransferObjects\DocumentDto;
use Ibiz\Contracts\DataTransferObjects\PartyDto;
use Ibiz\Contracts\DataTransferObjects\TransactionDto;
use Ibiz\Contracts\Events\DocumentCreated;
use Ibiz\Contracts\Events\DocumentDeleted;
use Ibiz\Contracts\Events\PartyCreated;
use Ibiz\Contracts\Events\TransactionPosted;
use Ibiz\Contracts\Interfaces\DocumentRepositoryInterface;
use PHPUnit\Framework\TestCase;

class ContractsPackageTest extends TestCase
{
    public function test_document_dto_round_trips(): void
    {
        $dto = new DocumentDto('sales_invoice', 42, '7', ['total_amount' => 1000]);

        $this->assertSame('sales_invoice', $dto->documentType);
        $this->assertSame(42, $dto->documentId);
        $this->assertSame('7', $dto->companyId);

        $restored = DocumentDto::fromArray($dto->toArray());

        $this->assertSame($dto->toArray(), $restored->toArray());
    }

    public function test_party_dto_round_trips(): void
    {
        $dto = new PartyDto(11, '7', 'customer', ['is_active' => true]);

        $this->assertSame('customer', $dto->partyType);

        $restored = PartyDto::fromArray($dto->toArray());

        $this->assertSame($dto->toArray(), $restored->toArray());
    }

    public function test_transaction_dto_round_trips(): void
    {
        $dto = new TransactionDto('accounting', 'voucher', 5, '7', ['total_debit' => 500]);

        $this->assertSame('accounting', $dto->module);
        $this->assertSame('voucher', $dto->referenceType);

        $restored = TransactionDto::fromArray($dto->toArray());

        $this->assertSame($dto->toArray(), $restored->toArray());
    }

    public function test_document_created_event_payload(): void
    {
        $event = new DocumentCreated('sales_invoice', 42, '7', ['total_amount' => 1000]);

        $this->assertSame([
            'event' => 'document.created',
            'document_type' => 'sales_invoice',
            'document_id' => 42,
            'company_id' => '7',
            'data' => ['total_amount' => 1000],
        ], $event->payload());
    }

    public function test_document_deleted_event_payload(): void
    {
        $event = new DocumentDeleted('sales_invoice', 42, '7');

        $this->assertSame([
            'event' => 'document.deleted',
            'document_type' => 'sales_invoice',
            'document_id' => 42,
            'company_id' => '7',
        ], $event->payload());
    }

    public function test_party_created_event_payload(): void
    {
        $event = new PartyCreated(11, '7', 'supplier', ['pan' => '123']);

        $this->assertSame([
            'event' => 'party.created',
            'party_id' => 11,
            'company_id' => '7',
            'party_type' => 'supplier',
            'data' => ['pan' => '123'],
        ], $event->payload());
    }

    public function test_transaction_posted_event_payload(): void
    {
        $event = new TransactionPosted('inventory', 'stock_transaction', 9, '7', ['quantity' => 3]);

        $this->assertSame([
            'event' => 'transaction.posted',
            'module' => 'inventory',
            'reference_type' => 'stock_transaction',
            'reference_id' => 9,
            'company_id' => '7',
            'amounts' => ['quantity' => 3],
        ], $event->payload());
    }

    public function test_document_repository_interface_is_implementable(): void
    {
        $this->assertTrue(interface_exists(DocumentRepositoryInterface::class));

        $methods = get_class_methods(DocumentRepositoryInterface::class);

        $this->assertContains('find', $methods);
        $this->assertContains('findByReference', $methods);
    }
}
