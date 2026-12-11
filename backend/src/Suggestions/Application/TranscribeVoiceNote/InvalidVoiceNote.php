<?php

declare(strict_types=1);

namespace App\Suggestions\Application\TranscribeVoiceNote;

use App\Shared\Domain\Exception\InvalidArgument;

final class InvalidVoiceNote extends InvalidArgument
{
    public static function notAudio(): self
    {
        return new self('A voice note must be audio.');
    }
}
