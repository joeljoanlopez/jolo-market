<?php

declare(strict_types=1);

namespace App\Tests\Integration\Receipts\Infrastructure\Persistence\Migration;

use App\Receipts\Domain\Model\Receipt;
use App\Receipts\Domain\Port\ReceiptRepository;
use App\Receipts\Domain\ValueObject\ListId;
use App\Receipts\Domain\ValueObject\ReceiptId;
use App\Shared\Infrastructure\Persistence\Dbal\BinaryUuid;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * E23.14: receipts stored before E23 move to an owner and stay linked to their list (PD-187, PD-192).
 * The test database is migrated back to the version before E23, seeded as it was then and migrated
 * again.
 */
final class ReceiptOwnershipMigrationTest extends KernelTestCase
{
    private const string BEFORE_E23 = 'DoctrineMigrations\Version20261204100000';
    private const string LIST = '0193bbbb-0000-7000-8000-0000000000e1';
    private const string GONE_LIST = '0193bbbb-0000-7000-8000-0000000000e2';
    private const string MARIA = '0192f3a4-7b1c-7d2e-8f30-000000000001';
    private const string JOAN = '0192f3a4-7b1c-7d2e-8f30-000000000002';
    private const string PEDRO = '0192f3a4-7b1c-7d2e-8f30-000000000003';
    private const string OF_A_MEMBER = '0193aaaa-0000-7000-8000-0000000000e1';
    private const string OF_A_FORMER_MEMBER = '0193aaaa-0000-7000-8000-0000000000e2';
    private const string OF_THE_LIST_OWNER = '0193aaaa-0000-7000-8000-0000000000e3';
    private const string OF_A_GONE_LIST = '0193aaaa-0000-7000-8000-0000000000e4';

    private Connection $connection;

    protected function setUp(): void
    {
        $this->reboot();
        $this->connection->executeStatement('DELETE FROM receipt');
        $this->deleteList();
        $this->migrate(self::BEFORE_E23);
    }

    protected function tearDown(): void
    {
        // Back to the latest schema whatever happened, so the other tests find it.
        $this->migrate('latest');
        $this->connection->executeStatement('DELETE FROM receipt');
        $this->deleteList();
        parent::tearDown();
    }

    #[Test]
    public function existing_receipts_get_an_owner_a_share_link_and_keep_their_list(): void
    {
        // Maria owns the list and Joan is a member; Pedro uploaded a receipt and left.
        $this->insertList(self::LIST, self::MARIA, self::JOAN);
        $this->insertReceipt(self::OF_A_MEMBER, self::LIST, self::JOAN);
        $this->insertReceipt(self::OF_A_FORMER_MEMBER, self::LIST, self::PEDRO);
        $this->insertReceipt(self::OF_THE_LIST_OWNER, self::LIST, self::MARIA);
        $this->insertReceipt(self::OF_A_GONE_LIST, self::GONE_LIST, self::PEDRO);

        $this->migrate('latest');

        $ofAMember = $this->receipt(self::OF_A_MEMBER);
        self::assertSame(self::JOAN, $ofAMember->ownerId()->value());
        self::assertEquals([ListId::fromString(self::LIST)], $ofAMember->linkedListIds());
        self::assertSame([], $ofAMember->recipients());
        self::assertSame(self::MARIA, $this->receipt(self::OF_A_FORMER_MEMBER)->ownerId()->value());
        self::assertEquals([ListId::fromString(self::LIST)], $this->receipt(self::OF_A_FORMER_MEMBER)->linkedListIds());
        self::assertSame(self::MARIA, $this->receipt(self::OF_THE_LIST_OWNER)->ownerId()->value());
        self::assertSame(self::PEDRO, $this->receipt(self::OF_A_GONE_LIST)->ownerId()->value());
        self::assertSame([], $this->receipt(self::OF_A_GONE_LIST)->linkedListIds());
        self::assertSame(2, $ofAMember->version());
        self::assertSame('2026-11-14', $ofAMember->date()?->value());
        self::assertSame(1000, $ofAMember->total()?->cents());

        $tokens = array_map(fn (string $id): string => $this->receipt($id)->shareToken()->value(), [self::OF_A_MEMBER, self::OF_A_FORMER_MEMBER, self::OF_THE_LIST_OWNER, self::OF_A_GONE_LIST]);
        foreach ($tokens as $token) {
            self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/D', $token);
        }
        self::assertCount(4, array_unique($tokens));
    }

    /**
     * Doctrine freezes a migration once it ran, and the booted kernel keeps the same instances, so
     * every migrate run gets a fresh kernel.
     */
    private function migrate(string $version): void
    {
        $kernel = $this->reboot();
        $application = new Application($kernel);
        $tester = new CommandTester($application->find('doctrine:migrations:migrate'));
        $tester->execute(['version' => $version, '--allow-no-migration' => true], ['interactive' => false]);
        $tester->assertCommandIsSuccessful();
    }

    private function reboot(): KernelInterface
    {
        self::ensureKernelShutdown();
        $kernel = self::bootKernel();
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;

        return $kernel;
    }

    private function deleteList(): void
    {
        $this->connection->executeStatement('DELETE FROM shopping_list WHERE id = ?', [BinaryUuid::toDatabase(self::LIST)], [ParameterType::BINARY]);
    }

    private function insertList(string $id, string $ownerId, string ...$memberIds): void
    {
        $this->connection->insert(
            'shopping_list',
            [
                'id' => BinaryUuid::toDatabase($id),
                'owner_id' => BinaryUuid::toDatabase($ownerId),
                'share_token' => 'migration-test-list-token-0001',
                'name' => 'Compra semanal',
                'version' => 1,
                'created_at' => '2026-11-01 10:00:00',
                'updated_at' => '2026-11-01 10:00:00',
            ],
            ['id' => ParameterType::BINARY, 'owner_id' => ParameterType::BINARY],
        );
        foreach ($memberIds as $memberId) {
            $this->connection->insert(
                'list_member',
                ['list_id' => BinaryUuid::toDatabase($id), 'user_id' => BinaryUuid::toDatabase($memberId), 'joined_at' => '2026-11-02 10:00:00'],
                ['list_id' => ParameterType::BINARY, 'user_id' => ParameterType::BINARY],
            );
        }
    }

    /**
     * A confirmed receipt as E10 stored it: one list and its uploader.
     */
    private function insertReceipt(string $id, string $listId, string $uploaderId): void
    {
        $this->connection->insert(
            'receipt',
            [
                'id' => BinaryUuid::toDatabase($id),
                'list_id' => BinaryUuid::toDatabase($listId),
                'supermarket_id' => 'mercadona',
                'uploader_id' => BinaryUuid::toDatabase($uploaderId),
                'photo_type' => 'jpeg',
                'uploaded_at' => '2026-11-14 18:00:00',
                'status' => 'confirmed',
                'read_by' => 'ocr',
                'receipt_date' => '2026-11-14',
                'total_cents' => 1000,
                'version' => 2,
            ],
            ['id' => ParameterType::BINARY, 'list_id' => ParameterType::BINARY, 'uploader_id' => ParameterType::BINARY],
        );
    }

    private function receipt(string $id): Receipt
    {
        $receipts = self::getContainer()->get('test.receipts.repository');
        self::assertInstanceOf(ReceiptRepository::class, $receipts);

        return $receipts->findById(ReceiptId::fromString($id)) ?? self::fail('The receipt is gone.');
    }
}
