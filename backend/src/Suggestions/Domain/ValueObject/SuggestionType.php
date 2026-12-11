<?php

declare(strict_types=1);

namespace App\Suggestions\Domain\ValueObject;

/**
 * Nueva funcionalidad, Cambio or Bug (PD-204). Each one is an issue template of the repository
 * (PD-210); a suggestion without a type is "Sin tipo" (PD-207).
 */
enum SuggestionType: string
{
    case Feature = 'feature';
    case Change = 'change';
    case Bug = 'bug';

    public static function fromLabel(string $label): ?self
    {
        foreach (self::cases() as $type) {
            if ($type->label() === $label) {
                return $type;
            }
        }

        return null;
    }

    public function templateFile(): string
    {
        return $this->value.'.yml';
    }

    public function titlePrefix(): string
    {
        return match ($this) {
            self::Feature => '[Feature]: ',
            self::Change => '[Cambio]: ',
            self::Bug => '[Bug]: ',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Feature => 'enhancement',
            self::Change => 'change',
            self::Bug => 'bug',
        };
    }
}
