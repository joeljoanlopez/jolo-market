<?php

declare(strict_types=1);

namespace App\Tests\Unit\Recipes\Domain\Model;

use App\Recipes\Domain\Model\Recipe;
use App\Recipes\Domain\ValueObject\IngredientId;
use App\Recipes\Domain\ValueObject\RecipeId;
use App\Recipes\Domain\ValueObject\RecipeName;
use App\Recipes\Domain\ValueObject\ShareToken;
use App\Shared\Domain\ValueObject\UserId;
use PHPUnit\Framework\TestCase;

abstract class RecipeTestCase extends TestCase
{
    protected const string RECIPE = '0193cccc-0000-7000-8000-000000000001';
    protected const string MARIA = '0192f3a4-7b1c-7d2e-8f30-000000000001';
    protected const string JOAN = '0192f3a4-7b1c-7d2e-8f30-000000000002';
    protected const string PEDRO = '0192f3a4-7b1c-7d2e-8f30-000000000003';
    protected const string LENTILS = '0191bbbb-0000-7000-8000-000000000001';
    protected const string CHORIZO = '0191bbbb-0000-7000-8000-000000000002';
    protected const string TOKEN = 'kq3-Zx9_vQm3kT8wLr2Nf6Yb1Hc4Pj7Sd0Ga5Ue8Wq2';
    protected const string NEW_TOKEN = 'Zx9vQm3kT8wLr2Nf6Yb1Hc4Pj7Sd0Ga5Ue8Wq2Ki3Mo';

    private int $nextIngredient = 1;

    protected function newRecipe(): Recipe
    {
        return Recipe::create(
            RecipeId::fromString(self::RECIPE),
            self::user(self::MARIA),
            RecipeName::fromString('Lentejas'),
            ShareToken::fromString(self::TOKEN),
            self::at('10:00'),
        );
    }

    protected function nextIngredientId(): IngredientId
    {
        return IngredientId::fromString(\sprintf('0194dddd-0000-7000-8000-%012d', $this->nextIngredient++));
    }

    protected static function user(string $id): UserId
    {
        return UserId::fromString($id);
    }

    protected static function at(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-12-04 '.$time);
    }
}
