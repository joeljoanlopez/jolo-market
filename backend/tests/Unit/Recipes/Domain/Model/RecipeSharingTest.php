<?php

declare(strict_types=1);

namespace App\Tests\Unit\Recipes\Domain\Model;

use App\Recipes\Domain\Model\FreeTextIngredient;
use App\Recipes\Domain\Model\NotARecipient;
use App\Recipes\Domain\Model\OwnerCannotLeaveRecipe;
use App\Recipes\Domain\Model\ProductIngredient;
use App\Recipes\Domain\Model\RecipeNotFound;
use App\Recipes\Domain\Model\Recipient;
use App\Recipes\Domain\Model\RecipientNotFound;
use App\Recipes\Domain\ValueObject\IngredientQuantity;
use App\Recipes\Domain\ValueObject\IngredientText;
use App\Recipes\Domain\ValueObject\ListId;
use App\Recipes\Domain\ValueObject\ProductId;
use App\Recipes\Domain\ValueObject\RecipeId;
use App\Recipes\Domain\ValueObject\RecipeName;
use App\Recipes\Domain\ValueObject\ShareToken;
use PHPUnit\Framework\Attributes\Test;

final class RecipeSharingTest extends RecipeTestCase
{
    private const string COPY = '0193cccc-0000-7000-8000-000000000002';
    private const string WEEKLY = '0193aaaa-0000-7000-8000-000000000001';
    private const string PARTY = '0193aaaa-0000-7000-8000-000000000002';

    #[Test]
    public function a_user_who_opens_the_link_becomes_a_recipient(): void
    {
        $recipe = $this->newRecipe();

        $recipe->join(self::user(self::JOAN), self::at('11:00'));

        self::assertEquals([new Recipient(self::user(self::JOAN), self::at('11:00'))], $recipe->recipients());
        self::assertTrue($recipe->isFollowedBy(self::user(self::JOAN)));
        self::assertSame(2, $recipe->version());
    }

    #[Test]
    public function joining_again_changes_nothing(): void
    {
        $recipe = $this->newRecipe();
        $recipe->join(self::user(self::JOAN), self::at('11:00'));

        $recipe->join(self::user(self::JOAN), self::at('12:00'));

        self::assertEquals([new Recipient(self::user(self::JOAN), self::at('11:00'))], $recipe->recipients());
        self::assertSame(2, $recipe->version());
    }

    #[Test]
    public function the_owner_opening_their_own_link_changes_nothing(): void
    {
        $recipe = $this->newRecipe();

        $recipe->join(self::user(self::MARIA), self::at('11:00'));

        self::assertSame([], $recipe->recipients());
        self::assertFalse($recipe->isFollowedBy(self::user(self::MARIA)));
        self::assertSame(1, $recipe->version());
    }

    #[Test]
    public function a_recipient_stops_following_the_recipe(): void
    {
        $recipe = $this->newRecipe();
        $recipe->join(self::user(self::JOAN), self::at('11:00'));
        $recipe->join(self::user(self::PEDRO), self::at('11:30'));

        $recipe->leave(self::user(self::JOAN), self::at('12:00'));

        self::assertEquals([new Recipient(self::user(self::PEDRO), self::at('11:30'))], $recipe->recipients());
        self::assertFalse($recipe->isFollowedBy(self::user(self::JOAN)));
    }

    #[Test]
    public function the_owner_cannot_stop_following_their_recipe(): void
    {
        $recipe = $this->newRecipe();

        $this->expectException(OwnerCannotLeaveRecipe::class);
        $recipe->leave(self::user(self::MARIA), self::at('12:00'));
    }

    #[Test]
    public function someone_who_does_not_follow_the_recipe_cannot_stop_following_it(): void
    {
        $recipe = $this->newRecipe();

        $this->expectException(NotARecipient::class);
        $recipe->leave(self::user(self::JOAN), self::at('12:00'));
    }

    #[Test]
    public function the_owner_removes_a_recipient_who_can_join_again(): void
    {
        $recipe = $this->newRecipe();
        $recipe->join(self::user(self::JOAN), self::at('11:00'));

        $recipe->removeRecipient(self::user(self::MARIA), self::user(self::JOAN), self::at('12:00'));
        self::assertSame([], $recipe->recipients());

        $recipe->join(self::user(self::JOAN), self::at('13:00'));
        self::assertEquals([new Recipient(self::user(self::JOAN), self::at('13:00'))], $recipe->recipients());
    }

    #[Test]
    public function removing_someone_who_is_not_a_recipient_fails(): void
    {
        $recipe = $this->newRecipe();

        $this->expectException(RecipientNotFound::class);
        $recipe->removeRecipient(self::user(self::MARIA), self::user(self::JOAN), self::at('12:00'));
    }

    #[Test]
    public function only_the_owner_removes_recipients(): void
    {
        $recipe = $this->newRecipe();
        $recipe->join(self::user(self::JOAN), self::at('11:00'));
        $recipe->join(self::user(self::PEDRO), self::at('11:00'));

        $this->expectException(RecipeNotFound::class);
        $recipe->removeRecipient(self::user(self::JOAN), self::user(self::PEDRO), self::at('12:00'));
    }

    #[Test]
    public function the_owner_regenerates_the_link_and_the_recipients_stay(): void
    {
        $recipe = $this->newRecipe();
        $recipe->join(self::user(self::JOAN), self::at('11:00'));

        $recipe->regenerateShareToken(self::user(self::MARIA), ShareToken::fromString(self::NEW_TOKEN), self::at('12:00'));

        self::assertSame(self::NEW_TOKEN, $recipe->shareToken()->value());
        self::assertTrue($recipe->isFollowedBy(self::user(self::JOAN)));
    }

    #[Test]
    public function only_the_owner_regenerates_the_link(): void
    {
        $recipe = $this->newRecipe();
        $recipe->join(self::user(self::JOAN), self::at('11:00'));

        $this->expectException(RecipeNotFound::class);
        $recipe->regenerateShareToken(self::user(self::JOAN), ShareToken::fromString(self::NEW_TOKEN), self::at('12:00'));
    }

    #[Test]
    public function only_the_owner_deletes_the_recipe(): void
    {
        $recipe = $this->newRecipe();
        $recipe->join(self::user(self::JOAN), self::at('11:00'));
        $recipe->delete(self::user(self::MARIA));

        $this->expectException(RecipeNotFound::class);
        $recipe->delete(self::user(self::JOAN));
    }

    #[Test]
    public function a_duplicate_is_an_independent_unshared_recipe_of_whoever_duplicates_it(): void
    {
        $recipe = $this->newRecipe();
        $recipe->addFreeTextIngredient($this->nextIngredientId(), IngredientText::fromString('sal'), IngredientQuantity::of(2), self::at('10:30'));
        $recipe->addProductIngredient($this->nextIngredientId(), ProductId::fromString(self::LENTILS), IngredientQuantity::of(3), self::at('10:30'));
        $recipe->join(self::user(self::PEDRO), self::at('11:00'));
        $recipe->linkToList(self::user(self::MARIA), ListId::fromString(self::WEEKLY), self::at('11:00'));
        $copyIds = [$this->nextIngredientId(), $this->nextIngredientId()];

        $copy = $recipe->duplicate(RecipeId::fromString(self::COPY), self::user(self::JOAN), ShareToken::fromString(self::NEW_TOKEN), $copyIds, self::at('12:00'));

        self::assertSame(self::COPY, $copy->id()->value());
        self::assertTrue($copy->isOwnedBy(self::user(self::JOAN)));
        self::assertSame('Lentejas', $copy->name()->value());
        self::assertSame(self::NEW_TOKEN, $copy->shareToken()->value());
        self::assertSame([], $copy->recipients());
        self::assertSame([], $copy->linkedListIds());
        self::assertSame(0, $copy->loadedVersion());
        self::assertCount(2, $copy->ingredients());
        self::assertTrue($copy->ingredients()[0]->id()->equals($copyIds[0]));
        self::assertEquals(new FreeTextIngredient(IngredientText::fromString('sal')), $copy->ingredients()[0]->content());
        self::assertSame(2, $copy->ingredients()[0]->quantity()->value());
        self::assertEquals(new ProductIngredient(ProductId::fromString(self::LENTILS)), $copy->ingredients()[1]->content());
        self::assertSame(3, $copy->ingredients()[1]->quantity()->value());

        // The original does not change.
        self::assertSame(5, $recipe->version());
        $copy->rename(RecipeName::fromString('Mis lentejas'), self::at('12:30'));
        self::assertSame('Lentejas', $recipe->name()->value());
    }

    #[Test]
    public function the_owner_links_the_recipe_to_lists_idempotently(): void
    {
        $recipe = $this->newRecipe();

        $recipe->linkToList(self::user(self::MARIA), ListId::fromString(self::WEEKLY), self::at('11:00'));
        $recipe->linkToList(self::user(self::MARIA), ListId::fromString(self::PARTY), self::at('11:00'));
        $recipe->linkToList(self::user(self::MARIA), ListId::fromString(self::WEEKLY), self::at('11:30'));

        self::assertEquals([ListId::fromString(self::WEEKLY), ListId::fromString(self::PARTY)], $recipe->linkedListIds());
        self::assertTrue($recipe->isLinkedTo(ListId::fromString(self::PARTY)));
        self::assertSame(3, $recipe->version());
    }

    #[Test]
    public function the_owner_unlinks_a_list_idempotently(): void
    {
        $recipe = $this->newRecipe();
        $recipe->linkToList(self::user(self::MARIA), ListId::fromString(self::WEEKLY), self::at('11:00'));
        $recipe->linkToList(self::user(self::MARIA), ListId::fromString(self::PARTY), self::at('11:00'));

        $recipe->unlinkFromList(self::user(self::MARIA), ListId::fromString(self::WEEKLY), self::at('12:00'));
        $recipe->unlinkFromList(self::user(self::MARIA), ListId::fromString(self::WEEKLY), self::at('12:30'));

        self::assertEquals([ListId::fromString(self::PARTY)], $recipe->linkedListIds());
        self::assertFalse($recipe->isLinkedTo(ListId::fromString(self::WEEKLY)));
        self::assertSame(4, $recipe->version());
    }

    #[Test]
    public function only_the_owner_links_a_recipe(): void
    {
        $recipe = $this->newRecipe();
        $recipe->join(self::user(self::JOAN), self::at('11:00'));

        $this->expectException(RecipeNotFound::class);
        $recipe->linkToList(self::user(self::JOAN), ListId::fromString(self::WEEKLY), self::at('11:00'));
    }

    #[Test]
    public function only_the_owner_unlinks_a_recipe(): void
    {
        $recipe = $this->newRecipe();
        $recipe->linkToList(self::user(self::MARIA), ListId::fromString(self::WEEKLY), self::at('11:00'));

        $this->expectException(RecipeNotFound::class);
        $recipe->unlinkFromList(self::user(self::JOAN), ListId::fromString(self::WEEKLY), self::at('11:00'));
    }

    #[Test]
    public function a_list_that_is_gone_is_forgotten_without_an_owner(): void
    {
        $recipe = $this->newRecipe();
        $recipe->linkToList(self::user(self::MARIA), ListId::fromString(self::WEEKLY), self::at('11:00'));

        $recipe->forgetList(ListId::fromString(self::WEEKLY), self::at('12:00'));
        $recipe->forgetList(ListId::fromString(self::WEEKLY), self::at('12:30'));

        self::assertSame([], $recipe->linkedListIds());
        self::assertSame(3, $recipe->version());
    }

    #[Test]
    public function a_copy_of_a_recipe_keeps_its_ingredients_apart(): void
    {
        $recipe = $this->newRecipe();
        $id = $this->nextIngredientId();
        $recipe->addFreeTextIngredient($id, IngredientText::fromString('sal'), IngredientQuantity::of(1), self::at('10:30'));

        $clone = clone $recipe;
        $clone->changeIngredientQuantity($id, IngredientQuantity::of(5), self::at('11:00'));

        self::assertSame(1, $recipe->ingredients()[0]->quantity()->value());
        self::assertSame(5, $clone->ingredients()[0]->quantity()->value());
    }
}
