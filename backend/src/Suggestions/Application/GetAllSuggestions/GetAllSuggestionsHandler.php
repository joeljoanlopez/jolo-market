<?php

declare(strict_types=1);

namespace App\Suggestions\Application\GetAllSuggestions;

use App\Shared\Domain\Clock;
use App\Shared\Domain\ValueObject\UserId;
use App\Suggestions\Application\IssueState;
use App\Suggestions\Application\IssueTracker;
use App\Suggestions\Application\IssueTrackerUnavailable;
use App\Suggestions\Application\SuggestionsNotAvailable;
use App\Suggestions\Application\SuggestionUserDirectory;
use App\Suggestions\Application\TrackedIssue;
use App\Suggestions\Domain\Model\Suggestion;
use App\Suggestions\Domain\Port\SuggestionRepository;
use App\Suggestions\Domain\ValueObject\SuggestionType;

/**
 * Every suggestion, for admins (PD-212): the repository's suggestion issues read live from GitHub,
 * including the ones opened by hand, with the author's username, the suggestion and its rewrite status
 * (PD-225, PD-226) when the issue came from the app.
 */
final readonly class GetAllSuggestionsHandler
{
    public function __construct(
        private IssueTracker $tracker,
        private SuggestionRepository $suggestions,
        private SuggestionUserDirectory $users,
        private Clock $clock,
    ) {
    }

    /**
     * @throws IssueTrackerUnavailable
     */
    public function __invoke(GetAllSuggestionsQuery $query): SuggestionIssuesView
    {
        if (!$this->tracker->isConfigured()) {
            throw SuggestionsNotAvailable::create();
        }
        if (!$this->users->isActiveAdmin(UserId::fromString($query->actorId))) {
            throw AllSuggestionsNotFound::create();
        }
        $state = IssueState::tryFrom($query->state) ?? throw InvalidSuggestionsPage::state();
        if ($query->page < 1) {
            throw InvalidSuggestionsPage::page();
        }

        $page = $this->tracker->listSuggestionIssues($state, $query->page);
        $suggestions = $this->suggestionsOf($page->issues);
        $authors = $this->authorsOf($suggestions);
        $now = $this->clock->now();

        return new SuggestionIssuesView(array_map(static fn (TrackedIssue $issue): SuggestionIssueView => new SuggestionIssueView(
            $issue->number,
            $issue->title,
            self::typeOf($issue)?->value,
            $issue->state->value,
            $issue->createdAt->format(\DATE_ATOM),
            $issue->url,
            $authors[$issue->number] ?? null,
            ($suggestions[$issue->number] ?? null)?->id()->value(),
            ($suggestions[$issue->number] ?? null)?->rewriteStatus($now)->value,
        ), $page->issues), $page->hasMore);
    }

    /**
     * @param list<TrackedIssue> $issues
     *
     * @return array<int, Suggestion> the stored suggestion by issue number, for the issues sent from the app
     */
    private function suggestionsOf(array $issues): array
    {
        if ([] === $issues) {
            return [];
        }
        $byNumber = [];
        foreach ($this->suggestions->byIssueNumbers(array_map(static fn (TrackedIssue $issue): int => $issue->number, $issues)) as $suggestion) {
            $byNumber[$suggestion->issue()->number()] = $suggestion;
        }

        return $byNumber;
    }

    /**
     * @param array<int, Suggestion> $suggestions by issue number
     *
     * @return array<int, string> username by issue number
     */
    private function authorsOf(array $suggestions): array
    {
        if ([] === $suggestions) {
            return [];
        }
        $usernames = $this->users->usernamesOf(array_values(array_map(static fn (Suggestion $s): UserId => $s->authorId(), $suggestions)));
        $authors = [];
        foreach ($suggestions as $suggestion) {
            $username = $usernames[$suggestion->authorId()->value()] ?? null;
            if (null !== $username) {
                $authors[$suggestion->issue()->number()] = $username;
            }
        }

        return $authors;
    }

    private static function typeOf(TrackedIssue $issue): ?SuggestionType
    {
        foreach (SuggestionType::cases() as $type) {
            if (\in_array($type->label(), $issue->labels, true)) {
                return $type;
            }
        }

        return null;
    }
}
