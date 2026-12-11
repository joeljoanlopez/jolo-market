<?php

declare(strict_types=1);

namespace App\Tests\Support\Suggestions;

use App\Suggestions\Application\Transcriber;
use App\Suggestions\Application\TranscriptionFailed;

final class InMemoryTranscriber implements Transcriber
{
    /** @var list<array{string, string}> */
    public array $calls = [];

    public function __construct(private readonly bool $configured = true, private readonly ?string $text = 'Quiero ver las ofertas')
    {
    }

    public static function notConfigured(): self
    {
        return new self(false);
    }

    public static function failing(): self
    {
        return new self(true, null);
    }

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function transcribe(string $audio, string $mimeType): string
    {
        $this->calls[] = [$audio, $mimeType];

        return $this->text ?? throw TranscriptionFailed::because('the fake is failing');
    }
}
