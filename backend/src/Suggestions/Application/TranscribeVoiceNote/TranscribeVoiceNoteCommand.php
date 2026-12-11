<?php

declare(strict_types=1);

namespace App\Suggestions\Application\TranscribeVoiceNote;

final readonly class TranscribeVoiceNoteCommand
{
    public function __construct(public string $audio, public string $mimeType)
    {
    }
}
