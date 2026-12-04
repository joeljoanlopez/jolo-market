<?php

declare(strict_types=1);

namespace App\Recipes\Infrastructure\Api;

use App\Shared\Infrastructure\Http\InvalidRequestBody;
use Symfony\Component\HttpFoundation\Request;

/**
 * The JSON body of a recipe request. A field of the wrong type is invalid input (422).
 */
final readonly class RecipeRequestBody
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

    public function string(string $name): ?string
    {
        $value = $this->fields[$name] ?? null;

        return null === $value || \is_string($value) ? $value : throw InvalidRecipeRequest::wrongType($name, 'a string');
    }

    public function requiredString(string $name): string
    {
        return $this->string($name) ?? throw InvalidRequestBody::missingString($name);
    }

    public function int(string $name): ?int
    {
        $value = $this->fields[$name] ?? null;

        return null === $value || \is_int($value) ? $value : throw InvalidRecipeRequest::wrongType($name, 'an integer');
    }

    public function requiredInt(string $name): int
    {
        return $this->int($name) ?? throw InvalidRecipeRequest::wrongType($name, 'an integer');
    }
}
