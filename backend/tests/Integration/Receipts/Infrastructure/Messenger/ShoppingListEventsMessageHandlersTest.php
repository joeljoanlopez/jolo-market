<?php

declare(strict_types=1);

namespace App\Tests\Integration\Receipts\Infrastructure\Messenger;

use App\Receipts\Domain\Model\Receipt;
use App\Receipts\Domain\Port\ReceiptPhotoStorage;
use App\Receipts\Domain\Port\ReceiptRepository;
use App\Receipts\Domain\ValueObject\ListId;
use App\Receipts\Domain\ValueObject\PhotoType;
use App\Receipts\Domain\ValueObject\ReceiptId;
use App\Receipts\Domain\ValueObject\ShareToken;
use App\Receipts\Domain\ValueObject\SupermarketId;
use App\Receipts\Infrastructure\Messenger\ShoppingListDeletedMessageHandler;
use App\Receipts\Infrastructure\Messenger\ShoppingListMemberLeftMessageHandler;
use App\Shared\Domain\ValueObject\UserId;
use App\ShoppingList\Application\ManageList\ShoppingListDeleted;
use App\ShoppingList\Application\ManageList\ShoppingListMemberLeft;
use App\Tests\Support\Receipts\SequentialShareTokenGenerator;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ShoppingListEventsMessageHandlersTest extends KernelTestCase
{
    private const string LIST = '0193bbbb-0000-7000-8000-000000000001';
    private const string RECEIPT = '0193aaaa-0000-7000-8000-000000000001';
    private const string MARIA = '0192f3a4-7b1c-7d2e-8f30-000000000001';
    private const string PEDRO = '0192f3a4-7b1c-7d2e-8f30-000000000003';

    private ReceiptRepository $receipts;
    private ReceiptPhotoStorage $photos;

    protected function setUp(): void
    {
        self::bootKernel();
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $connection->executeStatement('DELETE FROM receipt');
        $receipts = self::getContainer()->get('test.receipts.repository');
        $photos = self::getContainer()->get('test.receipts.photo_storage');
        self::assertInstanceOf(ReceiptRepository::class, $receipts);
        self::assertInstanceOf(ReceiptPhotoStorage::class, $photos);
        $this->receipts = $receipts;
        $this->photos = $photos;

        $id = ReceiptId::fromString(self::RECEIPT);
        $receipt = Receipt::upload($id, UserId::fromString(self::MARIA), SupermarketId::fromString('mercadona'), PhotoType::JPEG, ShareToken::fromString(SequentialShareTokenGenerator::nth(1)), new \DateTimeImmutable());
        $receipt->linkToList(UserId::fromString(self::MARIA), ListId::fromString(self::LIST));
        $this->receipts->save($receipt);
        $this->photos->store($id, 'photo');
    }

    #[Test]
    public function the_worker_unlinks_the_receipts_of_a_deleted_list_and_keeps_them(): void
    {
        $handler = self::getContainer()->get(ShoppingListDeletedMessageHandler::class);
        self::assertInstanceOf(ShoppingListDeletedMessageHandler::class, $handler);

        $handler(new ShoppingListDeleted(self::LIST));

        self::assertSame([], $this->receipt()->linkedListIds());
        self::assertSame('photo', $this->photos->read(ReceiptId::fromString(self::RECEIPT)));
    }

    #[Test]
    public function the_worker_unlinks_the_receipts_of_an_owner_who_left_the_list(): void
    {
        $handler = self::getContainer()->get(ShoppingListMemberLeftMessageHandler::class);
        self::assertInstanceOf(ShoppingListMemberLeftMessageHandler::class, $handler);

        $handler(new ShoppingListMemberLeft(self::LIST, self::PEDRO));
        self::assertCount(1, $this->receipt()->linkedListIds());

        $handler(new ShoppingListMemberLeft(self::LIST, self::MARIA));
        self::assertSame([], $this->receipt()->linkedListIds());
    }

    private function receipt(): Receipt
    {
        return $this->receipts->findById(ReceiptId::fromString(self::RECEIPT)) ?? self::fail('The receipt is gone.');
    }
}
