<?php

declare(strict_types=1);

namespace App\Tests\Integration\Suggestions\Infrastructure\Persistence\Dbal;

use App\Shared\Domain\ValueObject\UserId;
use App\Suggestions\Domain\Model\Suggestion;
use App\Suggestions\Domain\ValueObject\IssueReference;
use App\Suggestions\Domain\ValueObject\RewriteStatus;
use App\Suggestions\Domain\ValueObject\SuggestionId;
use App\Suggestions\Domain\ValueObject\SuggestionText;
use App\Suggestions\Domain\ValueObject\SuggestionType;
use App\Suggestions\Infrastructure\Persistence\Dbal\DbalSuggestionRepository;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DbalSuggestionRepositoryTest extends KernelTestCase
{
    private const string FIRST = '0193dddd-0000-7000-8000-000000000001';
    private const string SECOND = '0193dddd-0000-7000-8000-000000000002';
    private const string THIRD = '0193dddd-0000-7000-8000-000000000003';
    private const string MARIA = '0192f3a4-7b1c-7d2e-8f30-000000000001';
    private const string JOAN = '0192f3a4-7b1c-7d2e-8f30-000000000002';

    private DbalSuggestionRepository $repository;

    protected function setUp(): void
    {
        self::bootKernel();
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $connection->executeStatement('DELETE FROM suggestion');
        $this->repository = new DbalSuggestionRepository($connection);
    }

    #[Test]
    public function it_is_the_repository_the_application_gets(): void
    {
        self::assertInstanceOf(DbalSuggestionRepository::class, self::getContainer()->get('test.suggestions.repository'));
    }

    #[Test]
    public function it_saves_and_reloads_a_suggestion(): void
    {
        $text = 'Quiero ver las ofertas de la semana, con ñ y "comillas"'.str_repeat('.', 4900);
        $this->repository->save($this->suggestion(self::FIRST, self::MARIA, 112, SuggestionType::Feature, '10:00:00.123456', $text));

        $found = $this->repository->find(SuggestionId::fromString(self::FIRST));

        self::assertNotNull($found);
        self::assertSame(self::MARIA, $found->authorId()->value());
        self::assertSame($text, $found->text()->value());
        self::assertSame(SuggestionType::Feature, $found->type());
        self::assertSame([112, 'https://github.com/acme/market/issues/112', 'Título 112'], [$found->issue()->number(), $found->issue()->url(), $found->issue()->title()]);
        self::assertEquals(new \DateTimeImmutable('2026-12-11 10:00:00.123456', new \DateTimeZone('UTC')), $found->createdAt());
    }

    #[Test]
    public function a_suggestion_without_a_type_is_stored_as_such(): void
    {
        $this->repository->save($this->suggestion(self::FIRST, self::MARIA, 112, null));

        self::assertNull($this->repository->find(SuggestionId::fromString(self::FIRST))?->type());
    }

    #[Test]
    public function saving_again_stores_the_rewritten_issue_title_and_type(): void
    {
        $suggestion = $this->suggestion(self::FIRST, self::MARIA, 112, null);
        $this->repository->save($suggestion);

        $suggestion->issueRewritten('[Bug]: Tildes', SuggestionType::Bug);
        $this->repository->save($suggestion);

        $found = $this->repository->find(SuggestionId::fromString(self::FIRST));
        self::assertSame(['[Bug]: Tildes', SuggestionType::Bug], [$found?->issue()->title(), $found?->type()]);
    }

    #[Test]
    public function a_new_suggestion_is_stored_rewriting_since_it_was_sent(): void
    {
        $this->repository->save($this->suggestion(self::FIRST, self::MARIA, 112, null, '10:00:00.250000'));

        $found = $this->repository->find(SuggestionId::fromString(self::FIRST));

        self::assertNotNull($found);
        self::assertSame(RewriteStatus::Rewriting, $found->storedRewriteStatus());
        self::assertEquals(new \DateTimeImmutable('2026-12-11 10:00:00.250000', new \DateTimeZone('UTC')), $found->rewriteStartedAt());
    }

    #[Test]
    public function saving_again_stores_the_rewrite_status_and_when_it_was_retried(): void
    {
        $suggestion = $this->suggestion(self::FIRST, self::MARIA, 112, null);
        $this->repository->save($suggestion);
        $suggestion->rewriteFailed();
        $this->repository->save($suggestion);
        self::assertSame(RewriteStatus::Failed, $this->repository->find(SuggestionId::fromString(self::FIRST))?->storedRewriteStatus());

        $suggestion->retryRewrite(new \DateTimeImmutable('2026-12-11 12:00:00', new \DateTimeZone('UTC')));
        $this->repository->save($suggestion);

        $found = $this->repository->find(SuggestionId::fromString(self::FIRST));
        self::assertNotNull($found);
        self::assertSame(RewriteStatus::Rewriting, $found->storedRewriteStatus());
        self::assertEquals(new \DateTimeImmutable('2026-12-11 12:00:00', new \DateTimeZone('UTC')), $found->rewriteStartedAt());
    }

    #[Test]
    public function an_unknown_suggestion_is_not_found(): void
    {
        self::assertNull($this->repository->find(SuggestionId::fromString(self::FIRST)));
    }

    #[Test]
    public function it_lists_an_author_s_suggestions_newest_first(): void
    {
        $this->repository->save($this->suggestion(self::FIRST, self::MARIA, 112, null, '10:00'));
        $this->repository->save($this->suggestion(self::SECOND, self::JOAN, 113, null, '11:00'));
        $this->repository->save($this->suggestion(self::THIRD, self::MARIA, 114, null, '12:00'));

        self::assertSame([self::THIRD, self::FIRST], array_map(static fn (Suggestion $s): string => $s->id()->value(), $this->repository->byAuthor(UserId::fromString(self::MARIA))));
    }

    #[Test]
    public function it_finds_the_suggestions_of_some_issues(): void
    {
        $this->repository->save($this->suggestion(self::FIRST, self::MARIA, 112, null));
        $this->repository->save($this->suggestion(self::SECOND, self::JOAN, 113, null));

        $found = $this->repository->byIssueNumbers([113, 999]);

        self::assertSame([self::SECOND], array_map(static fn (Suggestion $s): string => $s->id()->value(), $found));
        self::assertSame([], $this->repository->byIssueNumbers([]));
    }

    private function suggestion(string $id, string $author, int $issue, ?SuggestionType $type, string $time = '10:00', string $text = 'Quiero ver las ofertas'): Suggestion
    {
        return Suggestion::submit(
            SuggestionId::fromString($id),
            UserId::fromString($author),
            SuggestionText::fromString($text),
            $type,
            IssueReference::of($issue, 'https://github.com/acme/market/issues/'.$issue, 'Título '.$issue),
            new \DateTimeImmutable('2026-12-11 '.$time, new \DateTimeZone('UTC')),
        );
    }
}
