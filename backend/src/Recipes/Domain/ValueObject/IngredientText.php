<?php

declare(strict_types=1);

namespace App\Recipes\Domain\ValueObject;

/**
 * The text of a free-text ingredient (PD-133): 1 to 120 characters after trimming.
 */
final readonly class IngredientText
{
    public const int MAX_LENGTH = 120;

    private function __construct(private string $value)
    {
    }

    public static function fromString(string $value): self
    {
        $trimmed = trim($value);
        if ('' === $trimmed || mb_strlen($trimmed) > self::MAX_LENGTH) {
            throw InvalidIngredientText::length(self::MAX_LENGTH);
        }

        return new self($trimmed);
    }

    public function value(): string
    {
        return $this->value;
    }
}
