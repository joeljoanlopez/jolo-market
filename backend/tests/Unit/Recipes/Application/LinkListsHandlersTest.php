<?php

declare(strict_types=1);

namespace App\Tests\Unit\Recipes\Application;

use App\Recipes\Application\GetRecipe\GetRecipeHandler;
use App\Recipes\Application\GetRecipe\GetRecipeQuery;
use App\Recipes\Application\LinkLists\RemoveLinksOfListCommand;
use App\Recipes\Application\LinkLists\RemoveLinksOfListHandler;
use App\Recipes\Application\LinkLists\UnlinkOwnerRecipesFromListCommand;
use App\Recipes\Application\LinkLists\UnlinkOwnerRecipesFromListHandler;
use App\Recipes\Application\LinkLists\UnlinkRecipeFromListCommand;
use App\Recipes\Application\LinkLists\UnlinkRecipeFromListHandler;
use App\Recipes\Application\RecipeListNotFound;
use App\Recipes\Domain\Model\RecipeNotFound;
use App\Recipes\Domain\ValueObject\ListId;
use PHPUnit\Framework\Attributes\Test;

final class LinkListsHandlersTest extends RecipeHandlersTestCase
{
    private const string UNKNOWN_LIST = '0193aaaa-0000-7000-8000-000000000099';

    #[Test]
    public function the_owner_links_the_recipe_to_a_list_they_own_or_have_joined(): void
    {
        $recipeId = $this->createRecipe();
        $this->lists->join(self::PARTY, self::MARIA);

        $this->linkToList(self::MARIA, $recipeId, self::WEEKLY);
        $this->linkToList(self::MARIA, $recipeId, self::PARTY);

        self::assertEquals([ListId::fromString(self::WEEKLY), ListId::fromString(self::PARTY)], $this->recipe($recipeId)->linkedListIds());
    }

    #[Test]
    public function a_list_the_owner_cannot_use_is_not_found(): void
    {
        $recipeId = $this->createRecipe();

        foreach ([self::PARTY, self::UNKNOWN_LIST, 'bad-id'] as $listId) {
            try {
                $this->linkToList(self::MARIA, $recipeId, $listId);
                self::fail('Expected RecipeListNotFound.');
            } catch (RecipeListNotFound) {
                $this->addToAssertionCount(1);
            }
        }
        self::assertSame([], $this->recipe($recipeId)->linkedListIds());
    }

    #[Test]
    public function only_the_owner_links_and_unlinks(): void
    {
        $recipeId = $this->sharedRecipe();
        $this->lists->join(self::WEEKLY, self::JOAN);

        try {
            $this->linkToList(self::JOAN, $recipeId, self::WEEKLY);
            self::fail('Expected RecipeNotFound.');
        } catch (RecipeNotFound) {
            $this->addToAssertionCount(1);
        }

        $this->linkToList(self::MARIA, $recipeId, self::WEEKLY);
        $this->expectException(RecipeNotFound::class);
        $this->unlink(self::PEDRO, $recipeId, self::WEEKLY);
    }

    #[Test]
    public function a_member_of_a_linked_list_gets_access_and_loses_it_after_leaving_the_list(): void
    {
        $recipeId = $this->linkedRecipe();

        self::assertSame('list', $this->view(self::PEDRO, $recipeId));

        $this->lists->leave(self::WEEKLY, self::PEDRO);
        $this->expectException(RecipeNotFound::class);
        $this->view(self::PEDRO, $recipeId);
    }

    #[Test]
    public function someone_who_joins_the_list_later_gets_the_recipe(): void
    {
        $recipeId = $this->linkedRecipe();

        $this->lists->join(self::WEEKLY, self::LAIA);

        self::assertSame('list', $this->view(self::LAIA, $recipeId));
    }

    #[Test]
    public function a_member_who_also_follows_the_link_keeps_the_recipe_after_leaving_the_list(): void
    {
        $recipeId = $this->linkedRecipe();
        $this->joinRecipe(self::PEDRO, $recipeId);

        $this->lists->leave(self::WEEKLY, self::PEDRO);

        self::assertSame('recipient', $this->view(self::PEDRO, $recipeId));
    }

    #[Test]
    public function an_unlinked_list_no_longer_gives_access_and_the_recipe_stays(): void
    {
        $recipeId = $this->linkedRecipe();

        $this->unlink(self::MARIA, $recipeId, self::WEEKLY);

        self::assertSame([], $this->recipe($recipeId)->linkedListIds());
        $this->expectException(RecipeNotFound::class);
        $this->view(self::PEDRO, $recipeId);
    }

    #[Test]
    public function the_owner_unlinks_a_list_they_are_no_longer_in(): void
    {
        $recipeId = $this->linkedRecipe();
        $this->lists->leave(self::WEEKLY, self::MARIA);

        $this->unlink(self::MARIA, $recipeId, self::WEEKLY);

        self::assertSame([], $this->recipe($recipeId)->linkedListIds());
    }

    #[Test]
    public function deleting_a_list_unlinks_its_recipes_without_deleting_them(): void
    {
        $first = $this->linkedRecipe('Lentejas');
        $second = $this->linkedRecipe('Garbanzos');
        $other = $this->createRecipe(self::JOAN, 'Paella');
        $this->linkToList(self::JOAN, $other, self::PARTY);

        $remove = new RemoveLinksOfListHandler($this->updater, $this->recipes, $this->clock);
        $remove(new RemoveLinksOfListCommand(self::WEEKLY));
        $remove(new RemoveLinksOfListCommand(self::WEEKLY));
        $remove(new RemoveLinksOfListCommand('bad-id'));

        self::assertSame([], $this->recipe($first)->linkedListIds());
        self::assertSame([], $this->recipe($second)->linkedListIds());
        self::assertCount(1, $this->recipe($other)->linkedListIds());
        self::assertSame(3, $this->recipes->count());
    }

    #[Test]
    public function a_member_leaving_a_list_unlinks_only_the_recipes_they_own_from_it(): void
    {
        $mine = $this->linkedRecipe();
        $this->lists->join(self::PARTY, self::MARIA);
        $this->linkToList(self::MARIA, $mine, self::PARTY);
        $pedros = $this->createRecipe(self::PEDRO, 'Tortilla');
        $this->linkToList(self::PEDRO, $pedros, self::WEEKLY);

        $unlink = new UnlinkOwnerRecipesFromListHandler($this->updater, $this->recipes, $this->clock);
        $unlink(new UnlinkOwnerRecipesFromListCommand(self::WEEKLY, self::PEDRO));
        $unlink(new UnlinkOwnerRecipesFromListCommand('bad-id', 'bad-id'));

        self::assertEquals([ListId::fromString(self::WEEKLY), ListId::fromString(self::PARTY)], $this->recipe($mine)->linkedListIds());
        self::assertSame([], $this->recipe($pedros)->linkedListIds());
    }

    private function unlink(string $actor, string $recipeId, string $listId): void
    {
        (new UnlinkRecipeFromListHandler($this->updater, $this->clock))(new UnlinkRecipeFromListCommand($actor, $recipeId, $listId));
    }

    private function view(string $actor, string $recipeId): string
    {
        return (new GetRecipeHandler($this->updater, $this->access, $this->catalog, $this->directory))(new GetRecipeQuery($actor, $recipeId))->role;
    }
}
