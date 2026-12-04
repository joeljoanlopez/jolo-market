<?php

declare(strict_types=1);

namespace App\Recipes\Domain\Model;

use App\Recipes\Domain\ValueObject\IngredientId;
use App\Recipes\Domain\ValueObject\IngredientQuantity;
use App\Recipes\Domain\ValueObject\IngredientText;
use App\Recipes\Domain\ValueObject\ListId;
use App\Recipes\Domain\ValueObject\ProductId;
use App\Recipes\Domain\ValueObject\RecipeId;
use App\Recipes\Domain\ValueObject\RecipeName;
use App\Recipes\Domain\ValueObject\ShareToken;
use App\Shared\Domain\ValueObject\UserId;

/**
 * A recipe of a user's recipe book (PD-136): a name and its ingredients (PD-132).
 *
 * The owner, the recipients who followed its secret link and the members of the lists it is
 * linked to see and edit it (PD-137, PD-139). List membership lives in ShoppingList, so the
 * application decides who may edit; the owner-only actions (delete, regenerate the link, remove
 * recipients, link lists) are checked here, and anyone else is told it does not exist (PD-15).
 *
 * Every real change moves the version (the ETag of the recipe, PD-174). The version it was loaded
 * with stays apart, so saving can check nobody saved in between (PD-43).
 */
final class Recipe
{
    public const int MAX_INGREDIENTS = 50;

    /**
     * @param list<Recipient>  $recipients
     * @param list<Ingredient> $ingredients
     * @param list<ListId>     $linkedListIds
     */
    private function __construct(
        private readonly RecipeId $id,
        private readonly UserId $ownerId,
        private RecipeName $name,
        private ShareToken $shareToken,
        private array $recipients,
        private array $ingredients,
        private array $linkedListIds,
        private readonly \DateTimeImmutable $createdAt,
        private \DateTimeImmutable $updatedAt,
        private int $version,
        private readonly int $loadedVersion,
    ) {
    }

    public static function create(RecipeId $id, UserId $ownerId, RecipeName $name, ShareToken $shareToken, \DateTimeImmutable $now): self
    {
        return new self($id, $ownerId, $name, $shareToken, [], [], [], $now, $now, 1, 0);
    }

    /**
     * Rebuilds a stored recipe. Only persistence adapters call it.
     *
     * @param list<Recipient>  $recipients    in the order they joined
     * @param list<Ingredient> $ingredients   in the order they were added
     * @param list<ListId>     $linkedListIds
     */
    public static function reconstitute(
        RecipeId $id,
        UserId $ownerId,
        RecipeName $name,
        ShareToken $shareToken,
        array $recipients,
        array $ingredients,
        array $linkedListIds,
        \DateTimeImmutable $createdAt,
        \DateTimeImmutable $updatedAt,
        int $version,
    ): self {
        return new self($id, $ownerId, $name, $shareToken, $recipients, $ingredients, $linkedListIds, $createdAt, $updatedAt, $version, $version);
    }

    public function __clone()
    {
        $this->ingredients = array_map(static fn (Ingredient $ingredient): Ingredient => clone $ingredient, $this->ingredients);
    }

    public function id(): RecipeId
    {
        return $this->id;
    }

    public function ownerId(): UserId
    {
        return $this->ownerId;
    }

    public function name(): RecipeName
    {
        return $this->name;
    }

    public function shareToken(): ShareToken
    {
        return $this->shareToken;
    }

    /**
     * @return list<Recipient>
     */
    public function recipients(): array
    {
        return $this->recipients;
    }

    /**
     * @return list<Ingredient> in the order they were added
     */
    public function ingredients(): array
    {
        return $this->ingredients;
    }

    /**
     * @return list<ListId>
     */
    public function linkedListIds(): array
    {
        return $this->linkedListIds;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function version(): int
    {
        return $this->version;
    }

    /**
     * The version it was loaded with; 0 for a recipe that was never saved.
     */
    public function loadedVersion(): int
    {
        return $this->loadedVersion;
    }

    public function hasUnsavedChanges(): bool
    {
        return $this->version !== $this->loadedVersion;
    }

    public function isOwnedBy(UserId $userId): bool
    {
        return $this->ownerId->equals($userId);
    }

    public function isFollowedBy(UserId $userId): bool
    {
        return null !== $this->recipientIndexOf($userId);
    }

    public function isLinkedTo(ListId $listId): bool
    {
        return null !== $this->linkIndexOf($listId);
    }

    /**
     * Idempotent; the owner opening their own link is a no-op. A removed recipient may follow it
     * again while the link is valid (PD-136, PD-137).
     */
    public function join(UserId $userId, \DateTimeImmutable $now): void
    {
        if ($this->isOwnedBy($userId) || $this->isFollowedBy($userId)) {
            return;
        }

        $this->recipients[] = new Recipient($userId, $now);
        $this->changed($now);
    }

    /**
     * PD-137: a recipient stops following on their own; the owner can only delete the recipe.
     */
    public function leave(UserId $actor, \DateTimeImmutable $now): void
    {
        if ($this->isOwnedBy($actor)) {
            throw OwnerCannotLeaveRecipe::create();
        }

        $this->dropRecipient($actor);
        $this->changed($now);
    }

    public function removeRecipient(UserId $actor, UserId $recipient, \DateTimeImmutable $now): void
    {
        $this->assertOwner($actor);
        if (!$this->isFollowedBy($recipient)) {
            throw RecipientNotFound::withId($recipient->value());
        }

        $this->dropRecipient($recipient);
        $this->changed($now);
    }

    /**
     * The old link stops working; current recipients stay (PD-137).
     */
    public function regenerateShareToken(UserId $actor, ShareToken $shareToken, \DateTimeImmutable $now): void
    {
        $this->assertOwner($actor);

        $this->shareToken = $shareToken;
        $this->changed($now);
    }

    /**
     * PD-137: only the owner deletes the recipe. The repository then removes it for everyone.
     */
    public function delete(UserId $actor): void
    {
        $this->assertOwner($actor);
    }

    /**
     * PD-171: a new recipe of $owner with the same name and ingredients, not shared and not linked.
     *
     * @param list<IngredientId> $ingredientIds one new id per ingredient, in order
     */
    public function duplicate(RecipeId $id, UserId $owner, ShareToken $shareToken, array $ingredientIds, \DateTimeImmutable $now): self
    {
        $copy = self::create($id, $owner, $this->name, $shareToken, $now);
        foreach ($this->ingredients as $index => $ingredient) {
            $copy->ingredients[] = Ingredient::of($ingredientIds[$index], $ingredient->content(), $ingredient->quantity());
        }

        return $copy;
    }

    /**
     * PD-139: only the owner links the recipe; linking twice is a no-op. Whether the owner may use
     * the list is the application's to check, as the list lives in another context.
     */
    public function linkToList(UserId $actor, ListId $listId, \DateTimeImmutable $now): void
    {
        $this->assertOwner($actor);
        if ($this->isLinkedTo($listId)) {
            return;
        }

        $this->linkedListIds[] = $listId;
        $this->changed($now);
    }

    public function unlinkFromList(UserId $actor, ListId $listId, \DateTimeImmutable $now): void
    {
        $this->assertOwner($actor);

        $this->forgetList($listId, $now);
    }

    /**
     * Drops the link to a list that was deleted, or that the owner is no longer in (PD-139,
     * PD-170). Nobody asks for it, so there is no actor.
     */
    public function forgetList(ListId $listId, \DateTimeImmutable $now): void
    {
        $index = $this->linkIndexOf($listId);
        if (null === $index) {
            return;
        }

        $links = $this->linkedListIds;
        unset($links[$index]);
        $this->linkedListIds = array_values($links);
        $this->changed($now);
    }

    public function rename(RecipeName $name, \DateTimeImmutable $now): void
    {
        $this->name = $name;
        $this->changed($now);
    }

    public function addFreeTextIngredient(IngredientId $ingredientId, IngredientText $text, IngredientQuantity $quantity, \DateTimeImmutable $now): void
    {
        $this->append(Ingredient::of($ingredientId, new FreeTextIngredient($text), $quantity), $now);
    }

    /**
     * PD-133: a product already in the recipe gets the quantity added instead of a second
     * ingredient; above 99 units it is refused.
     *
     * @return IngredientId the new ingredient, or the one the quantity was added to
     */
    public function addProductIngredient(IngredientId $ingredientId, ProductId $productId, IngredientQuantity $quantity, \DateTimeImmutable $now): IngredientId
    {
        foreach ($this->ingredients as $ingredient) {
            if ($ingredient->holdsProduct($productId)) {
                $ingredient->changeQuantity($ingredient->quantity()->add($quantity));
                $this->changed($now);

                return $ingredient->id();
            }
        }

        $this->append(Ingredient::of($ingredientId, new ProductIngredient($productId), $quantity), $now);

        return $ingredientId;
    }

    public function changeIngredientQuantity(IngredientId $ingredientId, IngredientQuantity $quantity, \DateTimeImmutable $now): void
    {
        if ($this->ingredients[$this->indexOf($ingredientId)]->changeQuantity($quantity)) {
            $this->changed($now);
        }
    }

    public function removeIngredient(IngredientId $ingredientId, \DateTimeImmutable $now): void
    {
        $ingredients = $this->ingredients;
        unset($ingredients[$this->indexOf($ingredientId)]);
        $this->ingredients = array_values($ingredients);
        $this->changed($now);
    }

    private function assertOwner(UserId $actor): void
    {
        if (!$this->isOwnedBy($actor)) {
            throw RecipeNotFound::withId($this->id->value());
        }
    }

    private function dropRecipient(UserId $userId): void
    {
        $index = $this->recipientIndexOf($userId) ?? throw NotARecipient::withId($userId->value());

        $recipients = $this->recipients;
        unset($recipients[$index]);
        $this->recipients = array_values($recipients);
    }

    private function recipientIndexOf(UserId $userId): ?int
    {
        foreach ($this->recipients as $index => $recipient) {
            if ($recipient->userId->equals($userId)) {
                return $index;
            }
        }

        return null;
    }

    private function linkIndexOf(ListId $listId): ?int
    {
        foreach ($this->linkedListIds as $index => $linked) {
            if ($linked->equals($listId)) {
                return $index;
            }
        }

        return null;
    }

    private function append(Ingredient $ingredient, \DateTimeImmutable $now): void
    {
        if (\count($this->ingredients) >= self::MAX_INGREDIENTS) {
            throw TooManyIngredients::limit(self::MAX_INGREDIENTS);
        }

        $this->ingredients[] = $ingredient;
        $this->changed($now);
    }

    private function indexOf(IngredientId $ingredientId): int
    {
        foreach ($this->ingredients as $index => $ingredient) {
            if ($ingredient->id()->equals($ingredientId)) {
                return $index;
            }
        }

        throw IngredientNotFound::withId($ingredientId->value());
    }

    private function changed(\DateTimeImmutable $now): void
    {
        ++$this->version;
        $this->updatedAt = $now;
    }
}
