<?php

declare(strict_types=1);

namespace App\Tests\Support\Recipes;

use App\Recipes\Domain\Model\Recipe;
use App\Recipes\Domain\Port\RecipeChangedConcurrently;
use App\Recipes\Domain\Port\RecipeRepository;
use App\Recipes\Domain\ValueObject\RecipeId;
use App\Recipes\Domain\ValueObject\ShareToken;
use App\Shared\Domain\ValueObject\UserId;

/**
 * Keeps copies, like database rows, and checks the loaded version on save like the DBAL
 * adapter. beforeNextSaves() simulates other people saving in between (PD-43).
 */
final class InMemoryRecipeRepository implements RecipeRepository
{
    /** @var array<string, Recipe> */
    private array $recipes = [];

    /** @var list<callable(self): void> */
    private array $concurrentSaves = [];

    private int $saves = 0;

    private bool $runningConcurrentSave = false;

    /**
     * Each callable runs right before one of the next saves, as another request would.
     *
     * @param callable(self): void ...$concurrentSaves
     */
    public function beforeNextSaves(callable ...$concurrentSaves): void
    {
        $this->concurrentSaves = array_values($concurrentSaves);
    }

    public function save(Recipe $recipe): void
    {
        $concurrentSave = $this->runningConcurrentSave ? null : array_shift($this->concurrentSaves);
        if (null !== $concurrentSave) {
            $this->runningConcurrentSave = true;
            try {
                $concurrentSave($this);
            } finally {
                $this->runningConcurrentSave = false;
            }
        }

        $stored = $this->recipes[$recipe->id()->value()] ?? null;
        if (($stored?->version() ?? 0) !== $recipe->loadedVersion()) {
            throw RecipeChangedConcurrently::withId($recipe->id()->value());
        }

        ++$this->saves;
        $this->recipes[$recipe->id()->value()] = self::asStored($recipe);
    }

    public function remove(Recipe $recipe): void
    {
        unset($this->recipes[$recipe->id()->value()]);
    }

    public function findById(RecipeId $id): ?Recipe
    {
        $recipe = $this->recipes[$id->value()] ?? null;

        return null === $recipe ? null : clone $recipe;
    }

    public function findByShareToken(ShareToken $shareToken): ?Recipe
    {
        foreach ($this->recipes as $recipe) {
            if ($recipe->shareToken()->equals($shareToken)) {
                return clone $recipe;
            }
        }

        return null;
    }

    public function findByUser(UserId $userId): array
    {
        return $this->matching(static fn (Recipe $recipe): bool => $recipe->isOwnedBy($userId) || $recipe->isFollowedBy($userId));
    }

    public function findLinkedToLists(array $listIds): array
    {
        return $this->matching(static function (Recipe $recipe) use ($listIds): bool {
            foreach ($listIds as $listId) {
                if ($recipe->isLinkedTo($listId)) {
                    return true;
                }
            }

            return false;
        });
    }

    public function saves(): int
    {
        return $this->saves;
    }

    public function count(): int
    {
        return \count($this->recipes);
    }

    /**
     * @param callable(Recipe): bool $condition
     *
     * @return list<Recipe>
     */
    private function matching(callable $condition): array
    {
        $found = [];
        foreach ($this->recipes as $recipe) {
            if ($condition($recipe)) {
                $found[] = clone $recipe;
            }
        }

        return $found;
    }

    /**
     * A saved recipe loads with its new version as the loaded one, as it would from the database.
     */
    private static function asStored(Recipe $recipe): Recipe
    {
        $copy = clone $recipe;

        return Recipe::reconstitute(
            $copy->id(),
            $copy->ownerId(),
            $copy->name(),
            $copy->shareToken(),
            $copy->recipients(),
            $copy->ingredients(),
            $copy->linkedListIds(),
            $copy->createdAt(),
            $copy->updatedAt(),
            $copy->version(),
        );
    }
}
