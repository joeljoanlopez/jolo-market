<?php

declare(strict_types=1);

namespace App\Recipes\Domain\Model;

use App\Recipes\Domain\ValueObject\IngredientText;

/**
 * "sal": named but never priced.
 */
final readonly class FreeTextIngredient implements IngredientContent
{
    public function __construct(public IngredientText $text)
    {
    }
}
