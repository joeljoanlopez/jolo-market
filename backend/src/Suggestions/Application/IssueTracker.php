<?php

declare(strict_types=1);

namespace App\Suggestions\Application;

use App\Suggestions\Domain\Issue\IssueDraft;
use App\Suggestions\Domain\ValueObject\IssueReference;

/**
 * Port to the repository's issues on GitHub (PD-204, PD-205). Every call that reaches GitHub throws
 * IssueTrackerUnavailable when it fails (network error, timeout, any non-2xx answer).
 */
interface IssueTracker
{
    /**
     * False when SUGGESTIONS_GITHUB_TOKEN or SUGGESTIONS_GITHUB_REPOSITORY is empty (PD-205).
     */
    public function isConfigured(): bool;

    /**
     * @throws IssueTrackerUnavailable
     */
    public function open(IssueDraft $issue): IssueReference;

    /**
     * Replaces the title, body and labels of an issue (PD-214).
     *
     * @throws IssueTrackerUnavailable
     */
    public function rewrite(int $number, IssueDraft $issue): void;

    /**
     * @param list<int> $numbers
     *
     * @return array<int, IssueState> by issue number; an issue that no longer exists is left out
     *
     * @throws IssueTrackerUnavailable
     */
    public function statesOf(array $numbers): array;

    /**
     * The issues labelled enhancement, change, bug or suggestion with the given state, newest first,
     * PAGE_SIZE per page (PD-212). Pull requests are left out.
     *
     * @param int $page from 1
     *
     * @throws IssueTrackerUnavailable
     */
    public function listSuggestionIssues(IssueState $state, int $page): TrackedIssuePage;
}
