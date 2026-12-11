<?php

declare(strict_types=1);

namespace App\Suggestions\Application\RewriteIssue;

/**
 * Asks the worker to rewrite a suggestion's issue. The worker marks its last automatic try (PD-224), so a
 * failure there makes the suggestion failed instead of being retried.
 */
final readonly class RewriteSuggestionIssueCommand
{
    public function __construct(public string $suggestionId, public bool $lastAttempt = false)
    {
    }

    public function asLastAttempt(): self
    {
        return new self($this->suggestionId, true);
    }
}
