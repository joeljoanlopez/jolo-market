<?php

declare(strict_types=1);

namespace App\Suggestions\Application\RetryRewrite;

use App\Shared\Domain\Exception\Conflict;

/**
 * Only the issue of an active suggestion is rewritten again: a closed or deleted one answers 409 (PD-226, PD-231).
 */
final class IssueNotOpen extends Conflict
{
    public static function create(): self
    {
        return new self('The issue of this suggestion is not open.');
    }
}
