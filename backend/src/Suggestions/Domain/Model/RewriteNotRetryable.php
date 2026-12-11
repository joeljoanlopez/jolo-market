<?php

declare(strict_types=1);

namespace App\Suggestions\Domain\Model;

use App\Shared\Domain\Exception\Conflict;

/**
 * Only a failed rewrite can be retried (PD-226): one rewriting or rewritten answers 409.
 */
final class RewriteNotRetryable extends Conflict
{
    public static function create(): self
    {
        return new self('Only a failed rewrite can be retried.');
    }
}
