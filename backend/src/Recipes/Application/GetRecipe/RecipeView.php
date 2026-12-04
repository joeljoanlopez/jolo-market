<?php

declare(strict_types=1);

namespace App\Recipes\Application\GetRecipe;

use App\Recipes\Application\UserList;

/**
 * The recipe as the actor sees it. $role is "owner", "recipient" or "list" (a member of a linked
 * list, PD-139). Only the owner gets the share token, the recipients and the linked lists.
 */
final readonly class RecipeView
{
    public const string OWNER = 'owner';
    public const string RECIPIENT = 'recipient';
    public const string LIST_MEMBER = 'list';

    /**
     * @param list<IngredientView> $ingredients in the order they were added
     * @param list<RecipeUserView> $recipients  in the order they joined
     * @param list<UserList>       $linkedLists
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $role,
        public int $version,
        public RecipeUserView $owner,
        public array $ingredients,
        public ?string $shareToken,
        public array $recipients,
        public array $linkedLists,
    ) {
    }
}
