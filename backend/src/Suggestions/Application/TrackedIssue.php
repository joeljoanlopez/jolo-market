<?php

declare(strict_types=1);

namespace App\Suggestions\Application;

/**
 * An issue of the repository as GitHub lists it (PD-212).
 */
final readonly class TrackedIssue
{
    /**
     * @param list<string> $labels
     */
    public function __construct(
        public int $number,
        public string $title,
        public array $labels,
        public IssueState $state,
        public \DateTimeImmutable $createdAt,
        public string $url,
    ) {
    }
}
