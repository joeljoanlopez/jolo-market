<?php

declare(strict_types=1);

namespace App\Recipes\Application;

/**
 * PD-132: recipes are listed by name, ignoring case and accents ("Álbondigas" before "arroz").
 */
final class RecipeNameOrder
{
    public static function compare(string $aName, string $aId, string $bName, string $bId): int
    {
        return [self::key($aName), $aId] <=> [self::key($bName), $bId];
    }

    private static function key(string $name): string
    {
        $decomposed = \Normalizer::normalize(mb_strtolower($name), \Normalizer::FORM_D);

        return preg_replace('/\p{Mn}+/u', '', \is_string($decomposed) ? $decomposed : $name) ?? $name;
    }
}
