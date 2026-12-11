<?php

declare(strict_types=1);

namespace App\Tests\Unit\Suggestions\Application;

use App\Suggestions\Application\TranscribeVoiceNote\InvalidVoiceNote;
use App\Suggestions\Application\TranscribeVoiceNote\TranscribeVoiceNoteCommand;
use App\Suggestions\Application\TranscribeVoiceNote\TranscribeVoiceNoteHandler;
use App\Suggestions\Application\TranscribeVoiceNote\TranscriptionNotAvailable;
use App\Suggestions\Application\TranscribeVoiceNote\VoiceNoteTooLarge;
use App\Suggestions\Application\TranscriptionFailed;
use App\Tests\Support\Suggestions\InMemoryIssueTracker;
use App\Tests\Support\Suggestions\InMemoryTranscriber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class TranscribeVoiceNoteHandlerTest extends TestCase
{
    private const string AUDIO = "\x1A\x45\xDF\xA3 webm audio";

    #[Test]
    public function it_answers_the_transcription_of_the_audio(): void
    {
        $transcriber = new InMemoryTranscriber(text: "  Quiero ver las ofertas \n");

        $text = (new TranscribeVoiceNoteHandler(new InMemoryIssueTracker(), $transcriber))(new TranscribeVoiceNoteCommand(self::AUDIO, 'audio/webm;codecs=opus'));

        self::assertSame('Quiero ver las ofertas', $text);
        self::assertSame([[self::AUDIO, 'audio/webm;codecs=opus']], $transcriber->calls);
    }

    #[Test]
    public function audio_of_exactly_10_mb_is_accepted(): void
    {
        $text = $this->transcribe(str_repeat('a', 10 * 1024 * 1024));

        self::assertSame('Quiero ver las ofertas', $text);
    }

    #[Test]
    public function audio_over_10_mb_is_too_large(): void
    {
        $this->expectException(VoiceNoteTooLarge::class);

        $this->transcribe(str_repeat('a', 10 * 1024 * 1024 + 1));
    }

    #[Test]
    #[DataProvider('notAudio')]
    public function content_that_is_not_audio_is_rejected(string $audio, string $mimeType): void
    {
        $this->expectException(InvalidVoiceNote::class);

        $this->transcribe($audio, $mimeType);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function notAudio(): iterable
    {
        yield 'an image' => [self::AUDIO, 'image/png'];
        yield 'no content' => ['', 'audio/webm'];
    }

    #[Test]
    public function without_transcription_voice_notes_are_not_available(): void
    {
        $this->expectException(TranscriptionNotAvailable::class);

        (new TranscribeVoiceNoteHandler(new InMemoryIssueTracker(), InMemoryTranscriber::notConfigured()))(new TranscribeVoiceNoteCommand(self::AUDIO, 'audio/webm'));
    }

    #[Test]
    public function without_github_voice_notes_are_not_available(): void
    {
        $transcriber = new InMemoryTranscriber();

        try {
            (new TranscribeVoiceNoteHandler(InMemoryIssueTracker::notConfigured(), $transcriber))(new TranscribeVoiceNoteCommand(self::AUDIO, 'audio/webm'));
            self::fail('The audio was transcribed.');
        } catch (TranscriptionNotAvailable) {
        }

        self::assertSame([], $transcriber->calls);
    }

    #[Test]
    public function a_transcription_failure_is_raised(): void
    {
        $this->expectException(TranscriptionFailed::class);

        (new TranscribeVoiceNoteHandler(new InMemoryIssueTracker(), InMemoryTranscriber::failing()))(new TranscribeVoiceNoteCommand(self::AUDIO, 'audio/webm'));
    }

    private function transcribe(string $audio, string $mimeType = 'audio/webm'): string
    {
        return (new TranscribeVoiceNoteHandler(new InMemoryIssueTracker(), new InMemoryTranscriber()))(new TranscribeVoiceNoteCommand($audio, $mimeType));
    }
}
