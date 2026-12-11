<?php

declare(strict_types=1);

namespace App\Tests\Functional\Suggestions\Infrastructure\Api;

use App\Tests\Support\Suggestions\InMemoryTranscriber;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class TranscriptionsApiTest extends SuggestionsApiTestCase
{
    private const string AUDIO = "\x1A\x45\xDF\xA3 webm audio";

    #[Test]
    public function a_voice_note_answers_its_transcription(): void
    {
        $this->start(transcriber: new InMemoryTranscriber(text: ' Quiero ver las ofertas '));

        $this->upload($this->audioFile(self::AUDIO, 'audio/webm'));

        self::assertResponseIsSuccessful();
        self::assertSame(['text' => 'Quiero ver las ofertas'], $this->json());
        self::assertSame([[self::AUDIO, 'audio/webm']], $this->transcriber->calls);
    }

    #[Test]
    public function audio_over_10_mb_is_413(): void
    {
        $this->start();

        $this->upload($this->audioFile(str_repeat('a', 10 * 1024 * 1024 + 1), 'audio/webm'));

        $this->assertProblem(413);
    }

    #[Test]
    public function content_that_is_not_audio_or_no_file_is_422(): void
    {
        $this->start();

        $this->upload($this->audioFile(self::AUDIO, 'image/png'));
        $this->assertProblem(422);
        $this->upload(null);
        $this->assertProblem(422);
    }

    #[Test]
    public function a_transcription_failure_is_502(): void
    {
        $this->start(transcriber: InMemoryTranscriber::failing());

        $this->upload($this->audioFile(self::AUDIO, 'audio/webm'));

        $this->assertProblem(502);
    }

    #[Test]
    public function without_transcription_it_is_404(): void
    {
        $this->start(transcriber: InMemoryTranscriber::notConfigured());

        $this->upload($this->audioFile(self::AUDIO, 'audio/webm'));

        $this->assertProblem(404);
    }

    private function upload(?UploadedFile $audio): void
    {
        $this->client->request('POST', '/api/suggestions/transcriptions', files: null === $audio ? [] : ['audio' => $audio], server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
    }

    private function audioFile(string $contents, string $mimeType): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'voice-note-');
        self::assertIsString($path);
        file_put_contents($path, $contents);

        return new UploadedFile($path, 'voice-note.webm', $mimeType, null, true);
    }
}
