<?php

declare(strict_types=1);

namespace App\Recipes\Application;

use App\Recipes\Domain\Model\Recipe;
use App\Recipes\Domain\Model\RecipeNotFound;
use App\Recipes\Domain\ValueObject\ListId;
use App\Shared\Domain\ValueObject\UserId;

/**
 * Who may see and edit a recipe: its owner, its recipients and the users of the lists it is
 * linked to (PD-137, PD-139). List membership is asked to ShoppingList every time, so the access
 * follows it: joining the list gives it, leaving takes it away.
 */
final readonly class RecipeAccess
{
    public function __construct(private UserLists $lists)
    {
    }

    public function roleOf(Recipe $recipe, UserId $actor): ?RecipeRole
    {
        if ($recipe->isOwnedBy($actor)) {
            return RecipeRole::Owner;
        }
        if ($recipe->isFollowedBy($actor)) {
            return RecipeRole::Recipient;
        }

        return [] === $this->listsThrough($recipe, $actor) ? null : RecipeRole::ListMember;
    }

    /**
     * @throws RecipeNotFound when the actor may not see the recipe (PD-15)
     */
    public function assertCanSee(Recipe $recipe, UserId $actor): RecipeRole
    {
        return $this->roleOf($recipe, $actor) ?? throw RecipeNotFound::withId($recipe->id()->value());
    }

    /**
     * @return list<UserList> the actor's lists the recipe is linked to
     */
    public function listsThrough(Recipe $recipe, UserId $actor): array
    {
        if ([] === $recipe->linkedListIds()) {
            return [];
        }

        return array_values(array_filter(
            $this->lists->listsOf($actor),
            static fn (UserList $list): bool => $recipe->isLinkedTo(ListId::fromString($list->id)),
        ));
    }
}
