<?php

declare(strict_types=1);

namespace App\Suggestions\Application\GetMySuggestions;

use App\Shared\Domain\Clock;
use App\Shared\Domain\ValueObject\UserId;
use App\Suggestions\Application\IssueState;
use App\Suggestions\Application\IssueTracker;
use App\Suggestions\Application\IssueTrackerUnavailable;
use App\Suggestions\Application\SuggestionsNotAvailable;
use App\Suggestions\Domain\Model\Suggestion;
use App\Suggestions\Domain\Port\SuggestionRepository;

/**
 * "Mis sugerencias" (PD-211): the actor's suggestions, newest first, with the status of their issue
 * read live from GitHub. When GitHub fails the list still shows, without the status; an issue that no
 * longer exists has no status either. Each one shows its rewrite status (PD-225).
 */
final readonly class GetMySuggestionsHandler
{
    public function __construct(private SuggestionRepository $suggestions, private IssueTracker $tracker, private Clock $clock)
    {
    }

    /**
     * @return list<MySuggestionView>
     */
    public function __invoke(GetMySuggestionsQuery $query): array
    {
        if (!$this->tracker->isConfigured()) {
            throw SuggestionsNotAvailable::create();
        }
        $mine = $this->suggestions->byAuthor(UserId::fromString($query->actorId));
        $states = $this->statesOf($mine);
        $now = $this->clock->now();

        return array_map(static fn (Suggestion $suggestion): MySuggestionView => new MySuggestionView(
            $suggestion->id()->value(),
            $suggestion->issue()->title(),
            $suggestion->type()?->value,
            $suggestion->createdAt()->format(\DATE_ATOM),
            $suggestion->issue()->number(),
            $suggestion->issue()->url(),
            isset($states[$suggestion->issue()->number()]) ? $states[$suggestion->issue()->number()]->value : MySuggestionView::UNKNOWN_STATUS,
            $suggestion->rewriteStatus($now)->value,
        ), $mine);
    }

    /**
     * @param list<Suggestion> $suggestions
     *
     * @return array<int, IssueState>
     */
    private function statesOf(array $suggestions): array
    {
        if ([] === $suggestions) {
            return [];
        }
        try {
            return $this->tracker->statesOf(array_map(static fn (Suggestion $s): int => $s->issue()->number(), $suggestions));
        } catch (IssueTrackerUnavailable) {
            return [];
        }
    }
}
