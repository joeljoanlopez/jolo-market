<?php

declare(strict_types=1);

namespace App\Recipes\Application\EditIngredients;

use App\Recipes\Domain\Model\IngredientNotFound;
use App\Recipes\Domain\ValueObject\IngredientId;
use App\Shared\Domain\ValueObject\InvalidUuid;

/**
 * Parses an ingredient id from a request: a malformed id is an unknown ingredient. Callers check
 * the access to the recipe first, so a stranger gets the recipe's 404.
 */
final class IngredientReference
{
    public static function parse(string $ingredientId): IngredientId
    {
        try {
            return IngredientId::fromString($ingredientId);
        } catch (InvalidUuid) {
            throw IngredientNotFound::withId($ingredientId);
        }
    }
}
