<?php

declare(strict_types=1);

namespace App\Suggestions\Application\TranscribeVoiceNote;

use App\Suggestions\Application\IssueTracker;
use App\Suggestions\Application\Transcriber;
use App\Suggestions\Application\TranscriptionFailed;

/**
 * Turns a voice note into text the user can correct before sending it (PD-204, PD-206, PD-209). The
 * audio is only passed to the transcription AI: it is never stored or logged.
 */
final readonly class TranscribeVoiceNoteHandler
{
    public const int MAX_AUDIO_BYTES = 10 * 1024 * 1024;

    public function __construct(private IssueTracker $tracker, private Transcriber $transcriber)
    {
    }

    /**
     * @throws TranscriptionFailed
     */
    public function __invoke(TranscribeVoiceNoteCommand $command): string
    {
        if (!$this->tracker->isConfigured() || !$this->transcriber->isConfigured()) {
            throw TranscriptionNotAvailable::create();
        }
        if (\strlen($command->audio) > self::MAX_AUDIO_BYTES) {
            throw VoiceNoteTooLarge::create(self::MAX_AUDIO_BYTES);
        }
        if ('' === $command->audio || !str_starts_with(strtolower($command->mimeType), 'audio/')) {
            throw InvalidVoiceNote::notAudio();
        }

        return trim($this->transcriber->transcribe($command->audio, $command->mimeType));
    }
}
