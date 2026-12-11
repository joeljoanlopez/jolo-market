<?php

declare(strict_types=1);

namespace App\Tests\Unit\Suggestions\Application;

use App\Suggestions\Application\GetAllSuggestions\AllSuggestionsNotFound;
use App\Suggestions\Application\GetAllSuggestions\GetAllSuggestionsHandler;
use App\Suggestions\Application\GetAllSuggestions\GetAllSuggestionsQuery;
use App\Suggestions\Application\GetAllSuggestions\InvalidSuggestionsPage;
use App\Suggestions\Application\GetAllSuggestions\SuggestionIssuesView;
use App\Suggestions\Application\GetAllSuggestions\SuggestionIssueView;
use App\Suggestions\Application\IssueState;
use App\Suggestions\Application\IssueTrackerUnavailable;
use App\Suggestions\Application\SuggestionsNotAvailable;
use App\Tests\Support\Suggestions\InMemoryIssueTracker;
use PHPUnit\Framework\Attributes\Test;

final class GetAllSuggestionsHandlerTest extends SuggestionHandlersTestCase
{
    #[Test]
    public function an_issue_opened_from_the_app_shows_its_author(): void
    {
        $this->submit('Quiero ver las ofertas de la semana', 'feature', self::JOAN);

        $item = $this->all()->items[0];

        self::assertSame(100, $item->number);
        self::assertSame('Quiero ver las ofertas de la semana', $item->title);
        self::assertSame('feature', $item->type);
        self::assertSame('open', $item->status);
        self::assertSame('2026-12-11T10:00:00+00:00', $item->createdAt);
        self::assertSame(InMemoryIssueTracker::URL.'100', $item->issueUrl);
        self::assertSame('joan', $item->author);
    }

    #[Test]
    public function an_issue_opened_from_the_app_has_its_suggestion_and_rewrite_status(): void
    {
        $id = $this->submit('Quiero ver las ofertas de la semana', 'feature', self::JOAN)->id;
        $this->clock->advance(new \DateInterval('PT46M'));

        $item = $this->all()->items[0];

        self::assertSame([$id, 'failed'], [$item->suggestionId, $item->rewriteStatus]);
    }

    #[Test]
    public function an_issue_opened_by_hand_is_listed_without_author(): void
    {
        $this->tracker->addIssue(7, '[Bug]: Falla el login', ['bug'], IssueState::Open, '2026-11-01 09:00:00');

        $item = $this->all()->items[0];

        self::assertSame([7, 'bug', null, null, null], [$item->number, $item->type, $item->author, $item->suggestionId, $item->rewriteStatus]);
    }

    #[Test]
    public function an_issue_labelled_suggestion_has_no_type(): void
    {
        $this->submit();

        self::assertNull($this->all()->items[0]->type);
    }

    #[Test]
    public function it_lists_the_issues_of_the_given_state(): void
    {
        $this->tracker->addIssue(7, 'Abierta', ['bug'], IssueState::Open, '2026-11-01 09:00:00');
        $this->tracker->addIssue(8, 'Cerrada', ['change'], IssueState::Closed, '2026-11-02 09:00:00');

        $closed = $this->all('closed')->items;

        self::assertSame([[8, 'closed', 'change']], array_map(static fn (SuggestionIssueView $i): array => [$i->number, $i->status, $i->type], $closed));
    }

    #[Test]
    public function it_pages_by_30(): void
    {
        for ($number = 1; $number <= 31; ++$number) {
            $this->tracker->addIssue($number, 'Issue '.$number, ['enhancement'], IssueState::Open, \sprintf('2026-11-%02d 09:00:00', $number % 28 + 1));
        }

        $first = $this->all('open', 1);
        $second = $this->all('open', 2);

        self::assertCount(30, $first->items);
        self::assertTrue($first->hasMore);
        self::assertCount(1, $second->items);
        self::assertFalse($second->hasMore);
    }

    #[Test]
    public function a_user_who_is_not_an_admin_gets_not_found(): void
    {
        $this->expectException(AllSuggestionsNotFound::class);

        $this->all(actorId: self::MARIA);
    }

    #[Test]
    public function an_unknown_state_is_rejected(): void
    {
        $this->expectException(InvalidSuggestionsPage::class);

        $this->all('pending');
    }

    #[Test]
    public function a_page_below_one_is_rejected(): void
    {
        $this->expectException(InvalidSuggestionsPage::class);

        $this->all('open', 0);
    }

    #[Test]
    public function a_github_failure_is_raised(): void
    {
        $this->tracker->failFromNowOn();

        $this->expectException(IssueTrackerUnavailable::class);

        $this->all();
    }

    #[Test]
    public function without_github_suggestions_are_not_available(): void
    {
        $this->expectException(SuggestionsNotAvailable::class);

        (new GetAllSuggestionsHandler(InMemoryIssueTracker::notConfigured(), $this->suggestions, $this->directory, $this->clock))(new GetAllSuggestionsQuery(self::ADMIN, 'open', 1));
    }

    private function all(string $state = 'open', int $page = 1, string $actorId = self::ADMIN): SuggestionIssuesView
    {
        return (new GetAllSuggestionsHandler($this->tracker, $this->suggestions, $this->directory, $this->clock))(new GetAllSuggestionsQuery($actorId, $state, $page));
    }
}
