<?php

declare(strict_types=1);

namespace App\Suggestions\Application\TranscribeVoiceNote;

use App\Shared\Domain\Exception\NotFound;

/**
 * Voice notes need GitHub and the transcription AI (PD-205, PD-207).
 */
final class TranscriptionNotAvailable extends NotFound
{
    public static function create(): self
    {
        return new self('Voice notes are not available.');
    }
}
