<?php

declare(strict_types=1);

namespace App\Suggestions\Application;

use App\Shared\Domain\Exception\Unavailable;

/**
 * The transcription AI failed (PD-207). The API answers 502.
 */
final class TranscriptionFailed extends Unavailable
{
    public static function because(string $reason): self
    {
        return new self('The transcription failed: '.$reason.'.');
    }
}
