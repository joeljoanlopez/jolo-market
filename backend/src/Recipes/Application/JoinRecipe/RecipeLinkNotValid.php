<?php

declare(strict_types=1);

namespace App\Recipes\Application\JoinRecipe;

use App\Shared\Domain\Exception\NotFound;

final class RecipeLinkNotValid extends NotFound
{
    public static function create(): self
    {
        return new self('The recipe link is not valid.');
    }
}
