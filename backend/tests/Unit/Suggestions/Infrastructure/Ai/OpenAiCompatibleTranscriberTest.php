<?php

declare(strict_types=1);

namespace App\Tests\Unit\Suggestions\Infrastructure\Ai;

use App\Suggestions\Application\TranscriptionFailed;
use App\Suggestions\Infrastructure\Ai\OpenAiCompatibleTranscriber;
use App\Tests\Support\InMemoryLogger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class OpenAiCompatibleTranscriberTest extends TestCase
{
    private const string ANSWERS = __DIR__.'/../../../../Fixtures/Suggestions/ai/';
    private const string AUDIO = "\x1A\x45\xDF\xA3 secret voice";

    /** @var list<array{method: string, url: string, options: array<mixed>}> */
    private array $requests = [];
    private InMemoryLogger $logger;

    protected function setUp(): void
    {
        $this->logger = new InMemoryLogger();
    }

    #[Test]
    public function it_is_configured_by_its_base_url(): void
    {
        self::assertTrue($this->transcriber()->isConfigured());
        self::assertFalse(new OpenAiCompatibleTranscriber(new MockHttpClient(), $this->logger, ' ', 'whisper-1', '', 120)->isConfigured());
    }

    #[Test]
    public function it_answers_the_recorded_transcription(): void
    {
        $text = $this->transcriber(new MockResponse((string) file_get_contents(self::ANSWERS.'transcription.json')))->transcribe(self::AUDIO, 'audio/webm;codecs=opus');

        self::assertSame(' Cuando busco café con tilde no me sale nada en el buscador.', $text);
    }

    #[Test]
    public function it_posts_the_audio_and_the_model_as_multipart(): void
    {
        $this->transcriber(new MockResponse('{"text":"Hola"}'))->transcribe(self::AUDIO, 'audio/webm;codecs=opus');

        $request = $this->requests[0];
        self::assertSame('POST', $request['method']);
        self::assertSame('http://whisper.test/v1/audio/transcriptions', $request['url']);
        $headers = self::headers($request);
        self::assertContains('Authorization: Bearer secret-key', $headers);
        $contentType = array_values(array_filter($headers, static fn (string $h): bool => str_starts_with($h, 'Content-Type: multipart/form-data; boundary=')));
        self::assertCount(1, $contentType);
        $boundary = substr($contentType[0], \strlen('Content-Type: multipart/form-data; boundary='));
        $body = $request['options']['body'] ?? null;
        self::assertIsString($body);
        self::assertSame(
            "--{$boundary}\r\nContent-Disposition: form-data; name=\"model\"\r\n\r\nwhisper-1\r\n"
            ."--{$boundary}\r\nContent-Disposition: form-data; name=\"file\"; filename=\"voice-note.webm\"\r\nContent-Type: audio/webm\r\n\r\n".self::AUDIO."\r\n"
            ."--{$boundary}--\r\n",
            $body,
        );
    }

    #[Test]
    #[DataProvider('extensions')]
    public function the_file_name_has_the_extension_of_its_type(string $mimeType, string $fileName): void
    {
        $this->transcriber(new MockResponse('{"text":"Hola"}'))->transcribe(self::AUDIO, $mimeType);

        $body = $this->requests[0]['options']['body'] ?? null;
        self::assertIsString($body);
        self::assertStringContainsString('filename="'.$fileName.'"', $body);
    }

    /**
     * @return iterable<array{string, string}>
     */
    public static function extensions(): iterable
    {
        yield ['audio/mp4', 'voice-note.m4a'];
        yield ['audio/ogg;codecs=opus', 'voice-note.ogg'];
        yield ['audio/mpeg', 'voice-note.mp3'];
        yield ['audio/wav', 'voice-note.wav'];
        yield ['audio/x-unknown', 'voice-note.webm'];
        yield ["audio/webm\r\nX-Injected: 1", 'voice-note.webm'];
    }

    #[Test]
    public function without_an_api_key_it_sends_no_authorization(): void
    {
        $transcriber = new OpenAiCompatibleTranscriber($this->client(new MockResponse('{"text":"Hola"}')), $this->logger, 'http://whisper.test/v1', 'whisper-1', '', 120);

        $transcriber->transcribe(self::AUDIO, 'audio/webm');

        self::assertEmpty(array_filter(self::headers($this->requests[0]), static fn (string $h): bool => str_starts_with($h, 'Authorization')));
    }

    #[Test]
    #[DataProvider('failures')]
    public function a_failure_is_raised_and_logged_without_the_audio_or_the_key(MockResponse $response): void
    {
        try {
            $this->transcriber($response)->transcribe(self::AUDIO, 'audio/webm');
            self::fail('The transcription did not fail.');
        } catch (TranscriptionFailed) {
        }

        self::assertCount(1, $this->logger->records);
        $logged = json_encode($this->logger->records, \JSON_THROW_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE);
        self::assertStringNotContainsString('secret', $logged);
    }

    /**
     * @return iterable<string, array{MockResponse}>
     */
    public static function failures(): iterable
    {
        yield 'server error' => [new MockResponse('{"error":"model not found"}', ['http_code' => 500])];
        yield 'no text' => [new MockResponse('{"segments":[]}')];
        yield 'not JSON' => [new MockResponse('secret voice')];
        yield 'network error' => [new MockResponse((static function (): \Generator {
            yield '';
            throw new TransportException('timeout');
        })())];
    }

    private function transcriber(MockResponse ...$responses): OpenAiCompatibleTranscriber
    {
        return new OpenAiCompatibleTranscriber($this->client(...$responses), $this->logger, 'http://whisper.test/v1/', 'whisper-1', 'secret-key', 120);
    }

    private function client(MockResponse ...$responses): MockHttpClient
    {
        return new MockHttpClient(function (string $method, string $url, array $options) use (&$responses): MockResponse {
            $this->requests[] = ['method' => $method, 'url' => $url, 'options' => $options];

            return array_shift($responses) ?? throw new \LogicException('Unexpected request.');
        });
    }

    /**
     * @param array{options: array<mixed>} $request
     *
     * @return list<string>
     */
    private static function headers(array $request): array
    {
        $headers = $request['options']['headers'] ?? [];
        self::assertIsArray($headers);

        return array_values(array_filter($headers, \is_string(...)));
    }
}
