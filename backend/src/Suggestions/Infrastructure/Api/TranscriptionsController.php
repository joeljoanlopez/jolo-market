<?php

declare(strict_types=1);

namespace App\Suggestions\Infrastructure\Api;

use App\Suggestions\Application\TranscribeVoiceNote\InvalidVoiceNote;
use App\Suggestions\Application\TranscribeVoiceNote\TranscribeVoiceNoteCommand;
use App\Suggestions\Application\TranscribeVoiceNote\TranscribeVoiceNoteHandler;
use App\Suggestions\Application\TranscribeVoiceNote\VoiceNoteTooLarge;
use App\Suggestions\Application\TranscriptionFailed;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * A voice note to text (PD-206, PD-209). Multipart with an "audio" file. The audio is read into memory,
 * passed to the transcription AI and dropped with the request: it is never stored or logged (PD-204).
 * nginx lets this route run for up to 180 s (PD-215).
 */
#[AsController]
final readonly class TranscriptionsController
{
    public function __construct(private TranscribeVoiceNoteHandler $transcribe)
    {
    }

    #[Route('/api/suggestions/transcriptions', name: 'api_suggestions_transcribe', methods: ['POST'])]
    public function __invoke(Request $request): JsonResponse
    {
        $audio = $request->files->get('audio');
        try {
            if ($audio instanceof UploadedFile && \in_array($audio->getError(), [\UPLOAD_ERR_INI_SIZE, \UPLOAD_ERR_FORM_SIZE], true)) {
                throw VoiceNoteTooLarge::create(TranscribeVoiceNoteHandler::MAX_AUDIO_BYTES);
            }
            $text = ($this->transcribe)(new TranscribeVoiceNoteCommand(self::contentsOf($audio), self::mimeTypeOf($audio)));
        } catch (VoiceNoteTooLarge $exception) {
            throw new HttpException(Response::HTTP_REQUEST_ENTITY_TOO_LARGE, $exception->getMessage(), $exception);
        } catch (TranscriptionFailed $exception) {
            throw new HttpException(Response::HTTP_BAD_GATEWAY, 'The transcription failed.', $exception);
        }

        return new JsonResponse(['text' => $text]);
    }

    /**
     * No file, or a broken upload, is no audio at all (422), checked after the availability (404).
     */
    private static function contentsOf(mixed $audio): string
    {
        if (!$audio instanceof UploadedFile || !$audio->isValid()) {
            return '';
        }
        $contents = file_get_contents($audio->getPathname());

        return false === $contents ? throw InvalidVoiceNote::notAudio() : $contents;
    }

    private static function mimeTypeOf(mixed $audio): string
    {
        return $audio instanceof UploadedFile ? $audio->getClientMimeType() : '';
    }
}
