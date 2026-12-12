<?php

declare(strict_types=1);

namespace App\Tests\Unit\Receipts\Application;

use App\Receipts\Application\ConfirmReceipt\ConfirmReceiptCommand;
use App\Receipts\Application\ConfirmReceipt\ConfirmReceiptHandler;
use App\Receipts\Application\EditReceipt\UpdateReceiptCommand;
use App\Receipts\Application\EditReceipt\UpdateReceiptHandler;
use App\Receipts\Application\JoinReceipt\JoinReceiptCommand;
use App\Receipts\Application\JoinReceipt\JoinReceiptHandler;
use App\Receipts\Application\LineLinker;
use App\Receipts\Application\LinkLists\LinkReceiptToListCommand;
use App\Receipts\Application\LinkLists\LinkReceiptToListHandler;
use App\Receipts\Application\ManageReceipt\DuplicateReceiptCommand;
use App\Receipts\Application\ManageReceipt\DuplicateReceiptHandler;
use App\Receipts\Application\ReadReceipt\ReadReceiptCommand;
use App\Receipts\Application\ReadReceipt\ReadReceiptHandler;
use App\Receipts\Application\ReceiptAccess;
use App\Receipts\Application\ReceiptUpdater;
use App\Receipts\Application\UploadReceipt\UploadReceiptCommand;
use App\Receipts\Application\UploadReceipt\UploadReceiptHandler;
use App\Receipts\Domain\Model\Receipt;
use App\Receipts\Domain\ValueObject\ReceiptId;
use App\Tests\Support\FixedClock;
use App\Tests\Support\Receipts\FakeReceiptReader;
use App\Tests\Support\Receipts\FixedReceiptSupermarkets;
use App\Tests\Support\Receipts\InMemoryProductLinkMemory;
use App\Tests\Support\Receipts\InMemoryReceiptPhotoStorage;
use App\Tests\Support\Receipts\InMemoryReceiptProductCatalog;
use App\Tests\Support\Receipts\InMemoryReceiptRepository;
use App\Tests\Support\Receipts\InMemoryReceiptUserDirectory;
use App\Tests\Support\Receipts\InMemoryUserLists;
use App\Tests\Support\Receipts\RecordingReceiptReadingQueue;
use App\Tests\Support\Receipts\SequentialShareTokenGenerator;
use App\Tests\Support\SequentialIdGenerator;
use PHPUnit\Framework\TestCase;

/**
 * Handlers wired to in-memory fakes. Maria owns "Compra semanal" (LIST), which Joan joined; Pedro
 * owns "Fiesta" (OTHER_LIST); Joan owns "Cena" (OTHER_LIST_OF_JOAN), which Pedro joined. By
 * default Maria uploads, linked to LIST, so Joan reaches the receipt as a list member and Pedro has
 * no access.
 */
abstract class ReceiptHandlersTestCase extends TestCase
{
    protected const string MARIA = '0192f3a4-7b1c-7d2e-8f30-000000000001';
    protected const string JOAN = '0192f3a4-7b1c-7d2e-8f30-000000000002';
    protected const string PEDRO = '0192f3a4-7b1c-7d2e-8f30-000000000003';
    protected const string LAIA = '0192f3a4-7b1c-7d2e-8f30-000000000004';
    protected const string LIST = '0193bbbb-0000-7000-8000-000000000001';
    protected const string OTHER_LIST = '0193bbbb-0000-7000-8000-000000000002';
    protected const string OTHER_LIST_OF_JOAN = '0193bbbb-0000-7000-8000-000000000003';
    protected const string UNKNOWN = '0193ffff-0000-7000-8000-000000000099';
    protected const string MILK = '0191bbbb-0000-7000-8000-000000000001';
    protected const string BREAD = '0191bbbb-0000-7000-8000-000000000002';
    protected const string ALDI_MILK = '0191bbbb-0000-7000-8000-000000000003';

    /** The smallest file with the JPEG signature. */
    protected const string JPEG = "\xFF\xD8\xFF\xE0jpeg";

    protected InMemoryReceiptRepository $receipts;
    protected InMemoryReceiptPhotoStorage $photos;
    protected InMemoryProductLinkMemory $memory;
    protected InMemoryReceiptProductCatalog $catalog;
    protected InMemoryReceiptUserDirectory $users;
    protected FixedReceiptSupermarkets $supermarkets;
    protected InMemoryUserLists $lists;
    protected SequentialShareTokenGenerator $tokens;
    protected FakeReceiptReader $reader;
    protected RecordingReceiptReadingQueue $queue;
    protected SequentialIdGenerator $ids;
    protected FixedClock $clock;

    protected function setUp(): void
    {
        $this->receipts = new InMemoryReceiptRepository();
        $this->photos = new InMemoryReceiptPhotoStorage();
        $this->memory = new InMemoryProductLinkMemory();
        $this->catalog = new InMemoryReceiptProductCatalog();
        $this->catalog->add(self::MILK, 'mercadona', 'Leche entera', 'Hacendado');
        $this->catalog->add(self::BREAD, 'mercadona', 'Pan de molde', 'Hacendado', available: false);
        $this->catalog->add(self::ALDI_MILK, 'aldi', 'Leche entera', 'Milsani');
        $this->users = new InMemoryReceiptUserDirectory([self::MARIA => 'maria', self::JOAN => 'joan', self::PEDRO => 'pedro']);
        $this->supermarkets = new FixedReceiptSupermarkets(
            ['mercadona' => 'Mercadona', 'aldi' => 'Aldi', 'bonpreu' => 'Bonpreu i Esclat'],
            ['mercadona', 'aldi'],
        );
        $this->lists = new InMemoryUserLists();
        $this->lists->add(self::LIST, 'Compra semanal', self::MARIA, self::JOAN);
        $this->lists->add(self::OTHER_LIST, 'Fiesta', self::PEDRO);
        $this->lists->add(self::OTHER_LIST_OF_JOAN, 'Cena', self::JOAN, self::PEDRO);
        $this->tokens = new SequentialShareTokenGenerator();
        $this->reader = new FakeReceiptReader();
        $this->queue = new RecordingReceiptReadingQueue();
        $this->ids = new SequentialIdGenerator();
        $this->clock = FixedClock::at('2026-11-14 18:00:00');
    }

    protected function upload(string $actor = self::MARIA, string $supermarket = 'mercadona', string $photo = self::JPEG, ?string $listId = self::LIST): string
    {
        return ($this->uploadHandler())(new UploadReceiptCommand($actor, $supermarket, $photo, $listId));
    }

    protected function uploadHandler(): UploadReceiptHandler
    {
        return new UploadReceiptHandler($this->lists, $this->supermarkets, $this->receipts, $this->photos, $this->queue, $this->tokens, $this->ids, $this->clock);
    }

    /**
     * An uploaded receipt that the worker read as nothing: an empty draft.
     */
    protected function draft(string $actor = self::MARIA, string $supermarket = 'mercadona', ?string $listId = self::LIST): string
    {
        $receiptId = $this->upload($actor, $supermarket, listId: $listId);
        $this->readByWorker($receiptId);

        return $receiptId;
    }

    /**
     * The worker reads the receipt with what $this->reader answers.
     */
    protected function readByWorker(string $receiptId): void
    {
        $this->readHandler()(new ReadReceiptCommand($receiptId));
    }

    protected function readHandler(): ReadReceiptHandler
    {
        return new ReadReceiptHandler($this->receipts, $this->photos, $this->reader, $this->lineLinker(), $this->ids, $this->clock);
    }

    protected function updater(): ReceiptUpdater
    {
        return new ReceiptUpdater($this->access(), $this->receipts);
    }

    protected function access(): ReceiptAccess
    {
        return new ReceiptAccess($this->lists);
    }

    protected function lineLinker(): LineLinker
    {
        return new LineLinker($this->memory, $this->catalog);
    }

    protected function join(string $actor, string $receiptId): string
    {
        return (new JoinReceiptHandler($this->updater(), $this->receipts, $this->clock))(new JoinReceiptCommand($actor, $this->receipt($receiptId)->shareToken()->value()));
    }

    protected function linkToList(string $actor, string $receiptId, string $listId): void
    {
        (new LinkReceiptToListHandler($this->updater(), $this->lists))(new LinkReceiptToListCommand($actor, $receiptId, $listId));
    }

    protected function updateReceipt(string $actor, string $receiptId, ?string $date, ?int $totalCents): void
    {
        (new UpdateReceiptHandler($this->updater(), $this->clock))(new UpdateReceiptCommand($actor, $receiptId, $date, $totalCents));
    }

    /**
     * A draft of $actor given a date and a total, then confirmed.
     */
    protected function confirmed(string $date, int $totalCents, string $supermarket = 'mercadona', string $actor = self::MARIA, ?string $listId = self::LIST): string
    {
        $receiptId = $this->draft($actor, $supermarket, $listId);
        $this->updateReceipt($actor, $receiptId, $date, $totalCents);
        (new ConfirmReceiptHandler($this->updater(), $this->memory))(new ConfirmReceiptCommand($actor, $receiptId));

        return $receiptId;
    }

    protected function duplicate(string $actor, string $receiptId): string
    {
        return ($this->duplicateHandler())(new DuplicateReceiptCommand($actor, $receiptId));
    }

    protected function duplicateHandler(): DuplicateReceiptHandler
    {
        return new DuplicateReceiptHandler($this->updater(), $this->receipts, $this->photos, $this->tokens, $this->ids, $this->clock);
    }

    /**
     * @param class-string<\Throwable> $exception
     */
    protected static function expectExceptionIn(string $exception, callable $action): void
    {
        try {
            $action();
            self::fail(\sprintf('Expected a %s.', $exception));
        } catch (\Throwable $thrown) {
            self::assertInstanceOf($exception, $thrown);
        }
    }

    protected function receipt(string $id): Receipt
    {
        return $this->receipts->findById(ReceiptId::fromString($id)) ?? self::fail('The receipt was not saved.');
    }
}
