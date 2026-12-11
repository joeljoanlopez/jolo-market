<?php

declare(strict_types=1);

namespace App\Suggestions\Application;

/**
 * Port to the transcription AI (PD-206). The audio is only passed through, never kept (PD-204).
 */
interface Transcriber
{
    /**
     * False when TRANSCRIPTION_AI_BASE_URL is empty (PD-207).
     */
    public function isConfigured(): bool;

    /**
     * @throws TranscriptionFailed on a network error, a timeout or a non-2xx answer (PD-207)
     */
    public function transcribe(string $audio, string $mimeType): string;
}
