<?php

declare(strict_types=1);

namespace App\Suggestions\Application\RewriteIssue;

/**
 * The issue AI or the edit of the issue failed on a try that is not the last one: the worker retries it (PD-224).
 */
final class IssueRewriteFailed extends \RuntimeException
{
    public static function of(string $suggestionId): self
    {
        return new self(\sprintf('The rewrite of the issue of suggestion %s failed; it will be retried.', $suggestionId));
    }
}
