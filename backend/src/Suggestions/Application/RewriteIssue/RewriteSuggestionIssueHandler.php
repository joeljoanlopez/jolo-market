<?php

declare(strict_types=1);

namespace App\Suggestions\Application\RewriteIssue;

use App\Suggestions\Application\IssueTracker;
use App\Suggestions\Application\IssueTrackerUnavailable;
use App\Suggestions\Application\IssueWriter;
use App\Suggestions\Domain\Issue\TemplatedIssue;
use App\Suggestions\Domain\Port\SuggestionRepository;
use App\Suggestions\Domain\ValueObject\SuggestionId;

/**
 * Run by the worker after a suggestion is sent (PD-214): the issue AI writes the issue from its
 * type's template (PD-210) and the issue is edited. When the AI is missing or fails, or the edit
 * fails, the issue stays as it was opened (PD-207), with no retry. The adapters log their failures.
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
        if (null === $suggestion || !$this->tracker->isConfigured()) {
            return;
        }
        $written = $this->writer->write($suggestion->text(), $suggestion->type());
        if (null === $written) {
            return;
        }

        $type = $suggestion->type() ?? $written->type;
        $issue = TemplatedIssue::from($type, $written->title, $written->answers, $suggestion->text());
        try {
            $this->tracker->rewrite($suggestion->issue()->number(), $issue);
        } catch (IssueTrackerUnavailable) {
            return;
        }

        $suggestion->issueRewritten($issue->title(), $type);
        $this->suggestions->save($suggestion);
    }
}
