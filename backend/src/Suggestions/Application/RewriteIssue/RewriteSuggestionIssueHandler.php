<?php

declare(strict_types=1);

namespace App\Suggestions\Application\RewriteIssue;

use App\Suggestions\Application\IssueTracker;
use App\Suggestions\Application\IssueTrackerUnavailable;
use App\Suggestions\Application\IssueWriter;
use App\Suggestions\Domain\Issue\TemplatedIssue;
use App\Suggestions\Domain\Model\Suggestion;
use App\Suggestions\Domain\Port\SuggestionRepository;
use App\Suggestions\Domain\ValueObject\SuggestionId;

/**
 * Run by the worker after a suggestion is sent or retried (PD-214, PD-226): the issue AI writes the issue
 * from its type's template (PD-210), the issue is edited and the suggestion is rewritten. Without the AI
 * nothing happens (PD-227). When the AI or the edit fails, the issue stays as it was (PD-207) and the
 * failure reaches the worker, which tries again (PD-224); on the last try the suggestion is failed
 * instead. The adapters log their failures.
 */
final readonly class RewriteSuggestionIssueHandler
{
    public function __construct(
        private SuggestionRepository $suggestions,
        private IssueWriter $writer,
        private IssueTracker $tracker,
    ) {
    }

    public function __invoke(RewriteSuggestionIssueCommand $command): void
    {
        $suggestion = $this->suggestions->find(SuggestionId::fromString($command->suggestionId));
        if (null === $suggestion || !$this->tracker->isConfigured() || !$this->writer->isConfigured()) {
            return;
        }
        $written = $this->writer->write($suggestion->text(), $suggestion->type());
        if (null === $written) {
            $this->failed($suggestion, $command);

            return;
        }

        $type = $suggestion->type() ?? $written->type;
        $issue = TemplatedIssue::from($type, $written->title, $written->answers, $suggestion->text());
        try {
            $this->tracker->rewrite($suggestion->issue()->number(), $issue);
        } catch (IssueTrackerUnavailable) {
            $this->failed($suggestion, $command);

            return;
        }

        $suggestion->issueRewritten($issue->title(), $type);
        $this->suggestions->save($suggestion);
    }

    /**
     * @throws IssueRewriteFailed unless it was the last try
     */
    private function failed(Suggestion $suggestion, RewriteSuggestionIssueCommand $command): void
    {
        if (!$command->lastAttempt) {
            throw IssueRewriteFailed::of($command->suggestionId);
        }
        $suggestion->rewriteFailed();
        $this->suggestions->save($suggestion);
    }
}
