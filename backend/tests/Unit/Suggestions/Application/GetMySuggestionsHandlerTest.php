<?php

declare(strict_types=1);

namespace App\Tests\Unit\Suggestions\Application;

use App\Suggestions\Application\GetMySuggestions\GetMySuggestionsHandler;
use App\Suggestions\Application\GetMySuggestions\GetMySuggestionsQuery;
use App\Suggestions\Application\GetMySuggestions\MySuggestionView;
use App\Suggestions\Application\SuggestionsNotAvailable;
use App\Tests\Support\Suggestions\InMemoryIssueTracker;
use App\Tests\Support\Suggestions\InMemoryIssueWriter;
use PHPUnit\Framework\Attributes\Test;

final class GetMySuggestionsHandlerTest extends SuggestionHandlersTestCase
{
    #[Test]
    public function it_lists_the_actor_s_suggestions_newest_first_with_their_issue(): void
    {
        $first = $this->submit('Quiero ver las ofertas de la semana', 'feature');
        $this->clock->advance(new \DateInterval('PT1H'));
        $second = $this->submit('La búsqueda falla con tildes', null);

        $mine = $this->mine(self::MARIA);

        self::assertSame([$second->id, $first->id], array_map(static fn (MySuggestionView $s): string => $s->id, $mine));
        self::assertSame('La búsqueda falla con tildes', $mine[0]->title);
        self::assertNull($mine[0]->type);
        self::assertSame('feature', $mine[1]->type);
        self::assertSame('2026-12-11T11:00:00+00:00', $mine[0]->createdAt);
        self::assertSame(101, $mine[0]->issueNumber);
        self::assertSame(InMemoryIssueTracker::URL.'101', $mine[0]->issueUrl);
        self::assertSame('open', $mine[0]->status);
    }

    #[Test]
    public function each_suggestion_shows_its_rewrite_status(): void
    {
        $failed = $this->submit('Quiero ver las ofertas de la semana')->id;
        $this->rewrite($failed, InMemoryIssueWriter::failing(), lastAttempt: true);
        $this->clock->advance(new \DateInterval('PT1M'));
        $this->submit('La búsqueda falla con tildes');

        self::assertSame(['rewriting', 'failed'], array_map(static fn (MySuggestionView $s): string => $s->rewriteStatus, $this->mine(self::MARIA)));
    }

    #[Test]
    public function a_suggestion_rewriting_for_more_than_45_minutes_shows_as_failed(): void
    {
        $this->submit();
        $this->clock->advance(new \DateInterval('PT46M'));

        self::assertSame('failed', $this->mine(self::MARIA)[0]->rewriteStatus);
    }

    #[Test]
    public function someone_else_s_suggestions_are_not_listed(): void
    {
        $this->submit('Quiero ver las ofertas de la semana', author: self::JOAN);

        self::assertSame([], $this->mine(self::MARIA));
    }

    #[Test]
    public function a_closed_issue_is_a_closed_suggestion(): void
    {
        $this->submit();
        $this->tracker->close(100);

        self::assertSame('closed', $this->mine(self::MARIA)[0]->status);
    }

    #[Test]
    public function the_status_is_unknown_for_all_when_github_fails(): void
    {
        $this->submit();
        $this->submit('Otra sugerencia diferente');
        $this->tracker->failFromNowOn();

        self::assertSame(['unknown', 'unknown'], array_map(static fn (MySuggestionView $s): string => $s->status, $this->mine(self::MARIA)));
    }

    #[Test]
    public function the_status_of_an_issue_that_no_longer_exists_is_unknown(): void
    {
        $this->submit();
        $this->tracker->delete(100);

        self::assertSame('unknown', $this->mine(self::MARIA)[0]->status);
    }

    #[Test]
    public function without_github_suggestions_are_not_available(): void
    {
        $this->expectException(SuggestionsNotAvailable::class);

        (new GetMySuggestionsHandler($this->suggestions, InMemoryIssueTracker::notConfigured(), $this->clock))(new GetMySuggestionsQuery(self::MARIA));
    }

    /**
     * @return list<MySuggestionView>
     */
    private function mine(string $actorId): array
    {
        return (new GetMySuggestionsHandler($this->suggestions, $this->tracker, $this->clock))(new GetMySuggestionsQuery($actorId));
    }
}
