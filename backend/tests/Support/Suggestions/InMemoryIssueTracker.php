<?php

declare(strict_types=1);

namespace App\Tests\Support\Suggestions;

use App\Suggestions\Application\IssueState;
use App\Suggestions\Application\IssueTracker;
use App\Suggestions\Application\IssueTrackerUnavailable;
use App\Suggestions\Application\TrackedIssue;
use App\Suggestions\Application\TrackedIssuePage;
use App\Suggestions\Domain\Issue\IssueDraft;
use App\Suggestions\Domain\ValueObject\IssueReference;

/**
 * A repository's issues kept in memory. Issues opened here are open and get the next number.
 */
final class InMemoryIssueTracker implements IssueTracker
{
    public const string URL = 'https://github.com/acme/market/issues/';

    /** @var array<int, IssueDraft> */
    public array $drafts = [];

    /** @var array<int, TrackedIssue> */
    private array $issues = [];
    private int $nextNumber = 100;
    private bool $failing = false;

    public function __construct(private readonly bool $configured = true)
    {
    }

    public static function notConfigured(): self
    {
        return new self(false);
    }

    public function failFromNowOn(): void
    {
        $this->failing = true;
    }

    /**
     * @param list<string> $labels
     */
    public function addIssue(int $number, string $title, array $labels, IssueState $state, string $createdAt): void
    {
        $this->issues[$number] = new TrackedIssue($number, $title, $labels, $state, new \DateTimeImmutable($createdAt), self::URL.$number);
    }

    public function close(int $number): void
    {
        $issue = $this->issues[$number];
        $this->issues[$number] = new TrackedIssue($issue->number, $issue->title, $issue->labels, IssueState::Closed, $issue->createdAt, $issue->url);
    }

    public function delete(int $number): void
    {
        unset($this->issues[$number], $this->drafts[$number]);
    }

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function open(IssueDraft $issue): IssueReference
    {
        $this->failIfFailing();
        $number = $this->nextNumber++;
        $this->drafts[$number] = $issue;
        $this->issues[$number] = new TrackedIssue($number, $issue->title(), $issue->labels(), IssueState::Open, new \DateTimeImmutable('2026-12-11 10:00:00'), self::URL.$number);

        return IssueReference::of($number, self::URL.$number, $issue->title());
    }

    public function rewrite(int $number, IssueDraft $issue): void
    {
        $this->failIfFailing();
        $this->drafts[$number] = $issue;
        $old = $this->issues[$number];
        $this->issues[$number] = new TrackedIssue($number, $issue->title(), $issue->labels(), $old->state, $old->createdAt, $old->url);
    }

    public function statesOf(array $numbers): array
    {
        $this->failIfFailing();
        $states = [];
        foreach ($numbers as $number) {
            if (isset($this->issues[$number])) {
                $states[$number] = $this->issues[$number]->state;
            }
        }

        return $states;
    }

    public function listSuggestionIssues(IssueState $state, int $page): TrackedIssuePage
    {
        $this->failIfFailing();
        $matching = array_values(array_filter(
            $this->issues,
            static fn (TrackedIssue $issue): bool => $issue->state === $state
                && [] !== array_intersect($issue->labels, ['enhancement', 'change', 'bug', 'suggestion']),
        ));
        usort($matching, static fn (TrackedIssue $a, TrackedIssue $b): int => [$b->createdAt, $b->number] <=> [$a->createdAt, $a->number]);
        $offset = ($page - 1) * TrackedIssuePage::PAGE_SIZE;

        return new TrackedIssuePage(\array_slice($matching, $offset, TrackedIssuePage::PAGE_SIZE), \count($matching) > $offset + TrackedIssuePage::PAGE_SIZE);
    }

    public function draft(int $number): IssueDraft
    {
        return $this->drafts[$number] ?? throw new \LogicException('No issue '.$number.'.');
    }

    private function failIfFailing(): void
    {
        if ($this->failing) {
            throw IssueTrackerUnavailable::because('the fake is failing');
        }
    }
}
