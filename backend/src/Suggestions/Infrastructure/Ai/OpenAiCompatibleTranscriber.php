<?php

declare(strict_types=1);

namespace App\Suggestions\Infrastructure\Ai;

use App\Suggestions\Application\Transcriber;
use App\Suggestions\Application\TranscriptionFailed;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * A Whisper model behind an OpenAI-compatible POST /audio/transcriptions (PD-206): one attempt, no
 * retry. The audio is only sent there, and nothing logged names the audio or the text (PD-204).
 */
final readonly class OpenAiCompatibleTranscriber implements Transcriber
{
    private const array EXTENSIONS = [
        'audio/webm' => 'webm',
        'audio/ogg' => 'ogg',
        'audio/mp4' => 'm4a',
        'audio/x-m4a' => 'm4a',
        'audio/mpeg' => 'mp3',
        'audio/wav' => 'wav',
        'audio/x-wav' => 'wav',
    ];

    public function __construct(
        private HttpClientInterface $http,
        private LoggerInterface $logger,
        private string $baseUrl,
        private string $model,
        private string $apiKey,
        private int $timeoutSeconds,
    ) {
    }

    public function isConfigured(): bool
    {
        return '' !== trim($this->baseUrl);
    }

    public function transcribe(string $audio, string $mimeType): string
    {
        $type = strtolower(trim(explode(';', $mimeType)[0]));
        if (1 !== preg_match('~^audio/[a-z0-9.+-]+$~', $type)) {
            $type = 'audio/webm';
        }
        $boundary = 'jolo-market-'.bin2hex(random_bytes(12));
        $headers = ['Content-Type' => 'multipart/form-data; boundary='.$boundary];
        if ('' !== $this->apiKey) {
            $headers['Authorization'] = 'Bearer '.$this->apiKey;
        }

        try {
            $response = $this->http->request('POST', rtrim($this->baseUrl, '/').'/audio/transcriptions', [
                'headers' => $headers,
                'body' => self::multipart($boundary, $this->model, $audio, $type),
                'timeout' => $this->timeoutSeconds,
                'max_duration' => $this->timeoutSeconds,
            ]);
            $status = $response->getStatusCode();
            if ($status < 200 || $status >= 300) {
                throw $this->failed('the server answered '.$status);
            }
            $answer = json_decode($response->getContent(), true);
        } catch (ExceptionInterface $exception) {
            throw $this->failed('the request failed: '.$exception::class);
        }

        $text = \is_array($answer) ? ($answer['text'] ?? null) : null;

        return \is_string($text) ? $text : throw $this->failed('the answer has no text');
    }

    private static function multipart(string $boundary, string $model, string $audio, string $type): string
    {
        $fileName = 'voice-note.'.(self::EXTENSIONS[$type] ?? 'webm');

        return "--{$boundary}\r\nContent-Disposition: form-data; name=\"model\"\r\n\r\n{$model}\r\n"
            ."--{$boundary}\r\nContent-Disposition: form-data; name=\"file\"; filename=\"{$fileName}\"\r\nContent-Type: {$type}\r\n\r\n{$audio}\r\n"
            ."--{$boundary}--\r\n";
    }

    private function failed(string $reason): TranscriptionFailed
    {
        $this->logger->warning('Voice note not transcribed: {reason}.', ['reason' => $reason]);

        return TranscriptionFailed::because($reason);
    }
}
