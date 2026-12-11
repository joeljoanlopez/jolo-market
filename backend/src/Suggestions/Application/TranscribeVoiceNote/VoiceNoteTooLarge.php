<?php

declare(strict_types=1);

namespace App\Suggestions\Application\TranscribeVoiceNote;

use App\Shared\Domain\Exception\InvalidArgument;

/**
 * PD-209: a voice note has at most 10 MB. The API answers 413.
 */
final class VoiceNoteTooLarge extends InvalidArgument
{
    public static function create(int $maxBytes): self
    {
        return new self(\sprintf('A voice note must be at most %d bytes.', $maxBytes));
    }
}
