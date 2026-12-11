<?php

declare(strict_types=1);

namespace App\Suggestions\Infrastructure\Api;

use App\Shared\Infrastructure\Http\InvalidRequestBody;
use Symfony\Component\HttpFoundation\Request;

/**
 * The JSON body of a suggestion: "text" and an optional "type". A field of the wrong type is a 422.
 */
final readonly class SuggestionRequestBody
{
    /**
     * @param array<mixed> $fields
     */
    private function __construct(private array $fields)
    {
    }

    public static function of(Request $request): self
    {
        $content = $request->getContent();
        if ('' === $content) {
            return new self([]);
        }

        try {
            $fields = json_decode($content, true, 16, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw InvalidRequestBody::notJson();
        }

        return \is_array($fields) ? new self($fields) : throw InvalidRequestBody::notJson();
    }

    public function text(): string
    {
        $text = $this->fields['text'] ?? null;

        return \is_string($text) ? $text : throw InvalidRequestBody::missingString('text');
    }

    public function type(): ?string
    {
        $type = $this->fields['type'] ?? null;

        return null === $type || \is_string($type) ? $type : throw InvalidRequestBody::missingString('type');
    }
}
