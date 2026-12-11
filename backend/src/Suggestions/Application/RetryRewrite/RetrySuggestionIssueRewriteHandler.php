<?php

declare(strict_types=1);

namespace App\Suggestions\Application\RetryRewrite;

use App\Shared\Domain\Clock;
use App\Shared\Domain\ValueObject\UserId;
use App\Suggestions\Application\IssueState;
use App\Suggestions\Application\IssueTracker;
use App\Suggestions\Application\IssueTrackerUnavailable;
use App\Suggestions\Application\IssueWriter;
use App\Suggestions\Application\SuggestionIssueQueue;
use App\Suggestions\Application\SuggestionIssueQueueUnavailable;
use App\Suggestions\Application\SuggestionUserDirectory;
use App\Suggestions\Domain\Model\RewriteNotRetryable;
use App\Suggestions\Domain\Model\Suggestion;
use App\Suggestions\Domain\Port\SuggestionRepository;
use App\Suggestions\Domain\ValueObject\RewriteStatus;
use App\Suggestions\Domain\ValueObject\SuggestionId;

/**
 * "Reintentar" (PD-226): the author or an admin asks the issue AI again for an active suggestion whose rewrite
 * failed. It is rewriting from now on, and the worker rewrites it with the usual retries (PD-224). When the
 * rewrite cannot be queued it stays failed (PD-230).
 */
final readonly class RetrySuggestionIssueRewriteHandler
{
    public function __construct(
        private SuggestionRepository $suggestions,
        private IssueTracker $tracker,
        private IssueWriter $writer,
        private SuggestionIssueQueue $queue,
        private SuggestionUserDirectory $users,
        private Clock $clock,
    ) {
    }

    /**
     * @throws SuggestionNotFound
     * @throws RewriteNotRetryable
     * @throws IssueNotOpen
     * @throws IssueTrackerUnavailable
     * @throws SuggestionIssueQueueUnavailable
     */
    public function __invoke(RetrySuggestionIssueRewriteCommand $command): void
    {
        $suggestion = $this->retryable($command);
        $now = $this->clock->now();
        if (RewriteStatus::Failed !== $suggestion->rewriteStatus($now)) {
            throw RewriteNotRetryable::create();
        }
        $number = $suggestion->issue()->number();
        if (IssueState::Open !== ($this->tracker->statesOf([$number])[$number] ?? null)) {
            throw IssueNotOpen::create();
        }

        $suggestion->retryRewrite($now);
        $this->suggestions->save($suggestion);
        try {
            $this->queue->requestRewrite($suggestion->id());
        } catch (SuggestionIssueQueueUnavailable $exception) {
            $suggestion->rewriteFailed();
            $this->suggestions->save($suggestion);

            throw $exception;
        }
    }

    private function retryable(RetrySuggestionIssueRewriteCommand $command): Suggestion
    {
        if (!$this->tracker->isConfigured() || !$this->writer->isConfigured()) {
            throw SuggestionNotFound::create();
        }
        $suggestion = $this->suggestions->find(SuggestionId::fromString($command->suggestionId));
        $actor = UserId::fromString($command->actorId);
        if (null === $suggestion || (!$suggestion->authorId()->equals($actor) && !$this->users->isActiveAdmin($actor))) {
            throw SuggestionNotFound::create();
        }

        return $suggestion;
    }
}
