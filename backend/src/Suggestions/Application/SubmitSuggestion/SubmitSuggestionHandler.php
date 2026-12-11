<?php

declare(strict_types=1);

namespace App\Suggestions\Application\SubmitSuggestion;

use App\Shared\Domain\Clock;
use App\Shared\Domain\IdGenerator;
use App\Shared\Domain\ValueObject\UserId;
use App\Suggestions\Application\IssueTracker;
use App\Suggestions\Application\IssueTrackerUnavailable;
use App\Suggestions\Application\SuggestionIssueQueue;
use App\Suggestions\Application\SuggestionsNotAvailable;
use App\Suggestions\Domain\Issue\UntemplatedIssue;
use App\Suggestions\Domain\Model\Suggestion;
use App\Suggestions\Domain\Port\SuggestionRepository;
use App\Suggestions\Domain\ValueObject\SuggestionId;
use App\Suggestions\Domain\ValueObject\SuggestionText;
use App\Suggestions\Domain\ValueObject\SuggestionType;

/**
 * Sends a suggestion (PD-204, PD-214): its issue opens at once without a template, and only then is
 * the suggestion stored and its rewrite by the issue AI queued. When GitHub fails nothing is stored
 * (PD-208), so every stored suggestion has its issue.
 */
final readonly class SubmitSuggestionHandler
{
    public function __construct(
        private IssueTracker $tracker,
        private SuggestionRepository $suggestions,
        private SuggestionIssueQueue $queue,
        private IdGenerator $ids,
        private Clock $clock,
    ) {
    }

    /**
     * @throws IssueTrackerUnavailable
     */
    public function __invoke(SubmitSuggestionCommand $command): SubmittedSuggestion
    {
        if (!$this->tracker->isConfigured()) {
            throw SuggestionsNotAvailable::create();
        }
        $text = SuggestionText::fromString($command->text);
        $type = null === $command->type ? null : (SuggestionType::tryFrom($command->type) ?? throw InvalidSuggestionType::create());

        $issue = $this->tracker->open(UntemplatedIssue::from($text, $type));

        $suggestion = Suggestion::submit(SuggestionId::fromString($this->ids->generate()->value()), UserId::fromString($command->actorId), $text, $type, $issue, $this->clock->now());
        $this->suggestions->save($suggestion);
        $this->queue->requestRewrite($suggestion->id());

        return new SubmittedSuggestion($suggestion->id()->value(), $issue->url());
    }
}
