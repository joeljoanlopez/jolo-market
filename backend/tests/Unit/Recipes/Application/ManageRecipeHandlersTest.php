<?php

declare(strict_types=1);

namespace App\Tests\Unit\Recipes\Application;

use App\Recipes\Application\JoinRecipe\JoinRecipeCommand;
use App\Recipes\Application\JoinRecipe\JoinRecipeHandler;
use App\Recipes\Application\JoinRecipe\RecipeLinkNotValid;
use App\Recipes\Application\ManageRecipe\DeleteRecipeCommand;
use App\Recipes\Application\ManageRecipe\DeleteRecipeHandler;
use App\Recipes\Application\ManageRecipe\DuplicateRecipeCommand;
use App\Recipes\Application\ManageRecipe\DuplicateRecipeHandler;
use App\Recipes\Application\ManageRecipe\LeaveRecipeCommand;
use App\Recipes\Application\ManageRecipe\LeaveRecipeHandler;
use App\Recipes\Application\ManageRecipe\RegenerateRecipeShareTokenCommand;
use App\Recipes\Application\ManageRecipe\RegenerateRecipeShareTokenHandler;
use App\Recipes\Application\ManageRecipe\RemoveRecipientCommand;
use App\Recipes\Application\ManageRecipe\RemoveRecipientHandler;
use App\Recipes\Application\ManageRecipe\RenameRecipeCommand;
use App\Recipes\Application\ManageRecipe\RenameRecipeHandler;
use App\Recipes\Domain\Model\NotARecipient;
use App\Recipes\Domain\Model\OwnerCannotLeaveRecipe;
use App\Recipes\Domain\Model\RecipeNotFound;
use App\Recipes\Domain\Model\RecipientNotFound;
use App\Recipes\Domain\ValueObject\InvalidRecipeName;
use App\Shared\Domain\ValueObject\UserId;
use App\Tests\Support\Recipes\SequentialShareTokenGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class ManageRecipeHandlersTest extends RecipeHandlersTestCase
{
    #[Test]
    public function a_user_creates_a_recipe_they_own_with_a_fresh_link(): void
    {
        $recipeId = $this->createRecipe(self::MARIA, '  Lentejas ');

        $recipe = $this->recipe($recipeId);
        self::assertSame('00000000-0000-4000-8000-000000000001', $recipeId);
        self::assertSame('Lentejas', $recipe->name()->value());
        self::assertTrue($recipe->isOwnedBy(UserId::fromString(self::MARIA)));
        self::assertSame(SequentialShareTokenGenerator::nth(1), $recipe->shareToken()->value());
    }

    #[Test]
    public function a_recipe_needs_a_valid_name(): void
    {
        $this->expectException(InvalidRecipeName::class);

        $this->createRecipe(name: str_repeat('a', 81));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function editors(): iterable
    {
        yield 'the owner' => [self::MARIA];
        yield 'a recipient' => [self::JOAN];
        yield 'a member of a linked list' => [self::PEDRO];
    }

    #[Test]
    #[DataProvider('editors')]
    public function the_owner_recipients_and_list_members_rename_the_recipe(string $actor): void
    {
        $recipeId = $this->sharedRecipe();
        $this->linkToList(self::MARIA, $recipeId, self::WEEKLY);

        $this->rename($actor, $recipeId, 'Lentejas de la abuela');

        self::assertSame('Lentejas de la abuela', $this->recipe($recipeId)->name()->value());
    }

    #[Test]
    public function a_stranger_cannot_rename_the_recipe(): void
    {
        $recipeId = $this->sharedRecipe();

        $this->expectException(RecipeNotFound::class);
        $this->rename(self::LAIA, $recipeId, 'Otra');
    }

    #[Test]
    public function an_unknown_or_malformed_recipe_is_not_found(): void
    {
        $this->expectException(RecipeNotFound::class);
        $this->rename(self::MARIA, 'not-a-uuid', 'Otra');
    }

    #[Test]
    public function the_owner_deletes_the_recipe_for_everyone(): void
    {
        $recipeId = $this->sharedRecipe();

        $this->delete(self::MARIA, $recipeId);

        self::assertSame(0, $this->recipes->count());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nonOwners(): iterable
    {
        yield 'a recipient' => [self::JOAN];
        yield 'a member of a linked list' => [self::PEDRO];
        yield 'a stranger' => [self::LAIA];
    }

    #[Test]
    #[DataProvider('nonOwners')]
    public function only_the_owner_deletes_the_recipe(string $actor): void
    {
        $recipeId = $this->sharedRecipe();
        $this->linkToList(self::MARIA, $recipeId, self::WEEKLY);

        try {
            $this->delete($actor, $recipeId);
            self::fail('Expected RecipeNotFound.');
        } catch (RecipeNotFound) {
            $this->addToAssertionCount(1);
        }

        self::assertSame(1, $this->recipes->count());
    }

    #[Test]
    #[DataProvider('nonOwners')]
    public function only_the_owner_regenerates_the_link(string $actor): void
    {
        $recipeId = $this->sharedRecipe();
        $this->linkToList(self::MARIA, $recipeId, self::WEEKLY);

        $this->expectException(RecipeNotFound::class);
        (new RegenerateRecipeShareTokenHandler($this->updater, $this->tokens, $this->clock))(new RegenerateRecipeShareTokenCommand($actor, $recipeId));
    }

    #[Test]
    #[DataProvider('nonOwners')]
    public function only_the_owner_removes_recipients(string $actor): void
    {
        $recipeId = $this->sharedRecipe();
        $this->linkToList(self::MARIA, $recipeId, self::WEEKLY);

        $this->expectException(RecipeNotFound::class);
        $this->removeRecipient($actor, $recipeId, self::JOAN);
    }

    #[Test]
    public function opening_the_link_saves_the_recipe_as_shared_and_again_changes_nothing(): void
    {
        $recipeId = $this->createRecipe();

        self::assertSame($recipeId, $this->joinRecipe(self::JOAN, $recipeId));
        $saves = $this->recipes->saves();
        self::assertSame($recipeId, $this->joinRecipe(self::JOAN, $recipeId));
        self::assertSame($recipeId, $this->joinRecipe(self::MARIA, $recipeId));

        self::assertCount(1, $this->recipe($recipeId)->recipients());
        self::assertSame($saves, $this->recipes->saves());
    }

    #[Test]
    public function an_unknown_malformed_or_regenerated_link_is_not_valid(): void
    {
        $recipeId = $this->createRecipe();
        $oldToken = $this->recipe($recipeId)->shareToken()->value();
        (new RegenerateRecipeShareTokenHandler($this->updater, $this->tokens, $this->clock))(new RegenerateRecipeShareTokenCommand(self::MARIA, $recipeId));

        foreach ([$oldToken, 'bad', SequentialShareTokenGenerator::nth(99)] as $token) {
            try {
                (new JoinRecipeHandler($this->updater, $this->recipes, $this->clock))(new JoinRecipeCommand(self::JOAN, $token));
                self::fail('Expected RecipeLinkNotValid.');
            } catch (RecipeLinkNotValid) {
                $this->addToAssertionCount(1);
            }
        }
        self::assertSame([], $this->recipe($recipeId)->recipients());
    }

    #[Test]
    public function regenerating_the_link_keeps_the_recipients(): void
    {
        $recipeId = $this->sharedRecipe();

        (new RegenerateRecipeShareTokenHandler($this->updater, $this->tokens, $this->clock))(new RegenerateRecipeShareTokenCommand(self::MARIA, $recipeId));

        self::assertSame(SequentialShareTokenGenerator::nth(2), $this->recipe($recipeId)->shareToken()->value());
        self::assertCount(1, $this->recipe($recipeId)->recipients());
    }

    #[Test]
    public function a_recipient_stops_following_and_can_follow_again_with_the_link(): void
    {
        $recipeId = $this->sharedRecipe();

        $this->leave(self::JOAN, $recipeId);
        self::assertFalse($this->recipe($recipeId)->isFollowedBy(UserId::fromString(self::JOAN)));

        $this->joinRecipe(self::JOAN, $recipeId);
        self::assertTrue($this->recipe($recipeId)->isFollowedBy(UserId::fromString(self::JOAN)));
    }

    #[Test]
    public function a_member_who_reaches_the_recipe_only_through_a_list_cannot_stop_following_it(): void
    {
        $recipeId = $this->linkedRecipe();

        $this->expectException(NotARecipient::class);
        $this->leave(self::PEDRO, $recipeId);
    }

    #[Test]
    public function the_owner_cannot_stop_following_their_recipe(): void
    {
        $recipeId = $this->createRecipe();

        $this->expectException(OwnerCannotLeaveRecipe::class);
        $this->leave(self::MARIA, $recipeId);
    }

    #[Test]
    public function a_stranger_who_stops_following_gets_not_found(): void
    {
        $recipeId = $this->createRecipe();

        $this->expectException(RecipeNotFound::class);
        $this->leave(self::LAIA, $recipeId);
    }

    #[Test]
    public function the_owner_removes_a_recipient(): void
    {
        $recipeId = $this->sharedRecipe();

        $this->removeRecipient(self::MARIA, $recipeId, self::JOAN);

        self::assertSame([], $this->recipe($recipeId)->recipients());
    }

    #[Test]
    public function removing_an_unknown_or_malformed_recipient_is_not_found(): void
    {
        $recipeId = $this->sharedRecipe();

        foreach ([self::LAIA, 'nobody'] as $userId) {
            try {
                $this->removeRecipient(self::MARIA, $recipeId, $userId);
                self::fail('Expected RecipientNotFound.');
            } catch (RecipientNotFound) {
                $this->addToAssertionCount(1);
            }
        }
    }

    #[Test]
    #[DataProvider('editors')]
    public function the_owner_recipients_and_list_members_duplicate_the_recipe_as_their_own(string $actor): void
    {
        $recipeId = $this->sharedRecipe();
        $this->linkToList(self::MARIA, $recipeId, self::WEEKLY);
        $this->addText($recipeId, 'sal', quantity: 2);
        $this->addProduct($recipeId, self::LENTILS, quantity: 3);

        $copyId = $this->duplicate($actor, $recipeId);

        $copy = $this->recipe($copyId);
        self::assertNotSame($recipeId, $copyId);
        self::assertTrue($copy->isOwnedBy(UserId::fromString($actor)));
        self::assertSame('Lentejas', $copy->name()->value());
        self::assertCount(2, $copy->ingredients());
        self::assertSame([], $copy->recipients());
        self::assertSame([], $copy->linkedListIds());
        self::assertFalse($copy->shareToken()->equals($this->recipe($recipeId)->shareToken()));
    }

    #[Test]
    public function a_stranger_cannot_duplicate_the_recipe(): void
    {
        $recipeId = $this->sharedRecipe();

        $this->expectException(RecipeNotFound::class);
        $this->duplicate(self::LAIA, $recipeId);
    }

    #[Test]
    public function a_concurrent_save_reruns_the_rename_on_the_fresh_recipe(): void
    {
        $recipeId = $this->sharedRecipe();
        $this->recipes->beforeNextSaves(function () use ($recipeId): void {
            $this->addText($recipeId, 'sal', self::JOAN);
        });

        $this->rename(self::MARIA, $recipeId, 'Lentejas estofadas');

        $recipe = $this->recipe($recipeId);
        self::assertSame('Lentejas estofadas', $recipe->name()->value());
        self::assertCount(1, $recipe->ingredients());
    }

    private function rename(string $actor, string $recipeId, string $name): void
    {
        (new RenameRecipeHandler($this->updater, $this->access, $this->clock))(new RenameRecipeCommand($actor, $recipeId, $name));
    }

    private function delete(string $actor, string $recipeId): void
    {
        (new DeleteRecipeHandler($this->updater, $this->recipes))(new DeleteRecipeCommand($actor, $recipeId));
    }

    private function leave(string $actor, string $recipeId): void
    {
        (new LeaveRecipeHandler($this->updater, $this->access, $this->clock))(new LeaveRecipeCommand($actor, $recipeId));
    }

    private function removeRecipient(string $actor, string $recipeId, string $userId): void
    {
        (new RemoveRecipientHandler($this->updater, $this->clock))(new RemoveRecipientCommand($actor, $recipeId, $userId));
    }

    private function duplicate(string $actor, string $recipeId): string
    {
        return (new DuplicateRecipeHandler($this->updater, $this->access, $this->recipes, $this->tokens, $this->ids, $this->clock))(new DuplicateRecipeCommand($actor, $recipeId));
    }
}
