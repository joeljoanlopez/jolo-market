<?php

declare(strict_types=1);

namespace App\Tests\Integration\Receipts\Infrastructure\Persistence\Migration;

use App\Receipts\Domain\Model\ReadResult;
use App\Receipts\Domain\Model\Receipt;
use App\Receipts\Domain\Port\ReceiptRepository;
use App\Receipts\Domain\ValueObject\PhotoType;
use App\Receipts\Domain\ValueObject\ReceiptId;
use App\Receipts\Domain\ValueObject\ShareToken;
use App\Receipts\Domain\ValueObject\SupermarketId;
use App\Shared\Domain\ValueObject\UserId;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * E28.6: receipts stored before E28 have no failed re-read (PD-238). The test database is migrated back to the
 * version before E28 and migrated again.
 */
final class ReceiptRereadMigrationTest extends KernelTestCase
{
    private const string BEFORE_E28 = 'DoctrineMigrations\Version20261212100000';
    private const string RECEIPT = '0193aaaa-0000-7000-8000-0000000000f1';
    private const string MARIA = '0192f3a4-7b1c-7d2e-8f30-000000000001';

    private Connection $connection;

    protected function setUp(): void
    {
        $this->reboot();
        $this->connection->executeStatement('DELETE FROM receipt');
    }

    protected function tearDown(): void
    {
        // Back to the latest schema whatever happened, so the other tests find it.
        $this->migrate('latest');
        $this->connection->executeStatement('DELETE FROM receipt');
        parent::tearDown();
    }

    #[Test]
    public function existing_receipts_have_no_failed_reread(): void
    {
        $receipt = Receipt::upload(ReceiptId::fromString(self::RECEIPT), UserId::fromString(self::MARIA), SupermarketId::fromString('mercadona'), PhotoType::JPEG, ShareToken::fromString('migration-test-receipt-token-01'), new \DateTimeImmutable('2026-11-14 18:00:00'));
        $receipt->completeReading(ReadResult::failed(), new \DateTimeImmutable('2026-11-14 18:01:00'));
        $receipt->startRereading();
        $receipt->rereadFailed();
        $this->receipts()->save($receipt);

        $this->migrate(self::BEFORE_E28);
        $this->migrate('latest');

        $loaded = $this->receipts()->findById(ReceiptId::fromString(self::RECEIPT)) ?? self::fail('The receipt is gone.');
        self::assertFalse($loaded->lastRereadFailed());
    }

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

    private function receipts(): ReceiptRepository
    {
        $receipts = self::getContainer()->get('test.receipts.repository');
        self::assertInstanceOf(ReceiptRepository::class, $receipts);

        return $receipts;
    }
}
