<?php

declare(strict_types=1);

namespace App\Suggestions\Application;

use App\Shared\Domain\Exception\Unavailable;

/**
 * GitHub did not answer, or answered with an error (PD-208, PD-212). The API answers 502.
 */
final class IssueTrackerUnavailable extends Unavailable
{
    public static function because(string $reason): self
    {
        return new self('GitHub failed: '.$reason.'.');
    }
}
