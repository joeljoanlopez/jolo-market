<?php

declare(strict_types=1);

namespace App\Suggestions\Application;

/**
 * One page of the repository's suggestion issues (PD-212).
 */
final readonly class TrackedIssuePage
{
    public const int PAGE_SIZE = 30;

    /**
     * @param list<TrackedIssue> $issues
     */
    public function __construct(public array $issues, public bool $hasMore)
    {
    }
}
