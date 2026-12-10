<?php

declare(strict_types=1);

namespace App\Tests\Functional\Receipts\Infrastructure\Api;

use App\Receipts\Application\ReadReceipt\ReadReceiptCommand;
use App\Receipts\Application\ReadReceipt\ReadReceiptHandler;
use App\Receipts\Domain\Model\Receipt;
use App\Receipts\Domain\Port\ReceiptPhotoStorage;
use App\Receipts\Domain\Port\ReceiptRepository;
use App\Receipts\Domain\ValueObject\ListId;
use App\Receipts\Domain\ValueObject\ReceiptId;
use App\Shared\Domain\ValueObject\UserId;
use App\ShoppingList\Domain\Model\ShoppingList;
use App\ShoppingList\Domain\Port\ShoppingListRepository;
use App\ShoppingList\Domain\ValueObject\ListName;
use App\ShoppingList\Domain\ValueObject\ShareToken;
use App\ShoppingList\Domain\ValueObject\ShoppingListId;
use App\Tests\Functional\ShoppingList\Infrastructure\Api\ShoppingListApiTestCase;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * Maria's shared list, which Joan joined; Pedro is an outsider. Uploads go through the real
 * use case and are linked to that list unless told otherwise (PD-183); the worker is simulated by
 * running the queued readings (the reader always fails, PD-127).
 */
abstract class ReceiptsApiTestCase extends ShoppingListApiTestCase
{
    protected const string JPEG = "\xFF\xD8\xFF\xE0jpeg-bytes";
    protected const string PEDRO_LIST = '0193aaaa-0000-7000-8000-000000000002';

    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $connection->executeStatement('DELETE FROM receipt');
        $connection->executeStatement('DELETE FROM receipt_product_link');
        $this->storeSharedList();
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        parent::tearDown();
    }

    /**
     * Uploads to /api/receipts, linked to $listId when given; $legacyList uses the list URL of E10.
     *
     * @param array<string, string> $server
     */
    protected function uploadPhoto(string $contents = self::JPEG, string $supermarketId = 'mercadona', ?string $listId = self::LIST, string $fileName = 'ticket.jpg', array $server = ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'], ?string $legacyList = null): void
    {
        $path = tempnam(sys_get_temp_dir(), 'receipt-');
        self::assertIsString($path);
        file_put_contents($path, $contents);
        $this->files[] = $path;

        $parameters = ['supermarketId' => $supermarketId];
        if (null !== $listId && null === $legacyList) {
            $parameters['listId'] = $listId;
        }

        $this->client->request(
            'POST',
            null === $legacyList ? '/api/receipts' : '/api/lists/'.$legacyList.'/receipts',
            parameters: $parameters,
            files: ['photo' => new UploadedFile($path, $fileName, 'image/jpeg', test: true)],
            server: $server,
        );
    }

    /**
     * Uploads a photo as the logged-in user and lets the worker read it into an empty draft.
     */
    protected function uploadedDraft(string $supermarketId = 'mercadona', ?string $listId = self::LIST): string
    {
        $this->uploadPhoto(supermarketId: $supermarketId, listId: $listId);
        self::assertResponseStatusCodeSame(202);
        $id = $this->json()['id'];
        self::assertIsString($id);
        $this->runWorker();

        return $id;
    }

    /**
     * Pedro's own list "Fiesta", which nobody else joined.
     */
    protected function storePedroList(): void
    {
        $lists = self::getContainer()->get('test.shopping_list.repository');
        self::assertInstanceOf(ShoppingListRepository::class, $lists);
        $lists->save(ShoppingList::create(
            ShoppingListId::fromString(self::PEDRO_LIST),
            UserId::fromString($this->pedro),
            ListName::fromString('Fiesta'),
            ShareToken::fromString('pedro-list-token-0000000000000000000000002'),
            new \DateTimeImmutable('2026-11-11 10:00:00'),
        ));
    }

    /**
     * The share token of a receipt, as its owner sees it.
     */
    protected function shareTokenOf(string $id): string
    {
        return ($this->storedReceipt($id) ?? self::fail('The receipt is not stored.'))->shareToken()->value();
    }

    protected function runWorker(): void
    {
        $transport = self::getContainer()->get('messenger.transport.receipts');
        self::assertInstanceOf(InMemoryTransport::class, $transport);
        $handler = self::getContainer()->get(ReadReceiptHandler::class);
        self::assertInstanceOf(ReadReceiptHandler::class, $handler);
        foreach ($transport->get() as $envelope) {
            $message = $envelope->getMessage();
            if ($message instanceof ReadReceiptCommand) {
                $handler($message);
            }
            $transport->ack($envelope);
        }
    }

    protected function storedReceipt(string $id): ?Receipt
    {
        return $this->receipts()->findById(ReceiptId::fromString($id));
    }

    /**
     * @return list<string>
     */
    protected function linkedListsOf(string $id): array
    {
        $receipt = $this->storedReceipt($id) ?? self::fail('The receipt is not stored.');

        return array_map(static fn (ListId $list): string => $list->value(), $receipt->linkedListIds());
    }

    protected function storedPhoto(string $id): ?string
    {
        $photos = self::getContainer()->get('test.receipts.photo_storage');
        self::assertInstanceOf(ReceiptPhotoStorage::class, $photos);

        return $photos->read(ReceiptId::fromString($id));
    }

    protected function receipts(): ReceiptRepository
    {
        $receipts = self::getContainer()->get('test.receipts.repository');
        self::assertInstanceOf(ReceiptRepository::class, $receipts);

        return $receipts;
    }
}
