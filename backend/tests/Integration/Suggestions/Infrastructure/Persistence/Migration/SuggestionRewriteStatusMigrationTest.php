<?php

declare(strict_types=1);

namespace App\Tests\Integration\Suggestions\Infrastructure\Persistence\Migration;

use App\Shared\Infrastructure\Persistence\Dbal\BinaryUuid;
use App\Suggestions\Domain\Port\SuggestionRepository;
use App\Suggestions\Domain\ValueObject\RewriteStatus;
use App\Suggestions\Domain\ValueObject\SuggestionId;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * E27.5: suggestions sent before E27 have no rewrite status, so they all start as failed (PD-228).
 * The test database is migrated back to E25, seeded as it was then and migrated again.
 */
final class SuggestionRewriteStatusMigrationTest extends KernelTestCase
{
    private const string BEFORE_E27 = 'DoctrineMigrations\Version20261211100000';
    private const string SENT_BEFORE = '0193dddd-0000-7000-8000-0000000000e1';
    private const string MARIA = '0192f3a4-7b1c-7d2e-8f30-000000000001';

    private Connection $connection;

    protected function setUp(): void
    {
        $this->reboot();
        $this->connection->executeStatement('DELETE FROM suggestion');
        $this->migrate(self::BEFORE_E27);
    }

    protected function tearDown(): void
    {
        // Back to the latest schema whatever happened, so the other tests find it.
        $this->migrate('latest');
        $this->connection->executeStatement('DELETE FROM suggestion');
        parent::tearDown();
    }

    #[Test]
    public function suggestions_sent_before_e27_are_failed(): void
    {
        $this->connection->insert('suggestion', [
            'id' => BinaryUuid::toDatabase(self::SENT_BEFORE),
            'author_id' => BinaryUuid::toDatabase(self::MARIA),
            'text' => 'La búsqueda falla con tildes',
            'type' => null,
            'issue_number' => 118,
            'issue_url' => 'https://github.com/acme/market/issues/118',
            'issue_title' => 'La búsqueda falla con tildes',
            'created_at' => '2026-12-11 10:00:00.000000',
        ], ['id' => ParameterType::BINARY, 'author_id' => ParameterType::BINARY]);

        $this->migrate('latest');

        $repository = self::getContainer()->get('test.suggestions.repository');
        self::assertInstanceOf(SuggestionRepository::class, $repository);
        $suggestion = $repository->find(SuggestionId::fromString(self::SENT_BEFORE));
        self::assertNotNull($suggestion);
        self::assertSame(RewriteStatus::Failed, $suggestion->storedRewriteStatus());
        self::assertEquals(new \DateTimeImmutable('2026-12-11 10:00:00', new \DateTimeZone('UTC')), $suggestion->rewriteStartedAt());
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
}
