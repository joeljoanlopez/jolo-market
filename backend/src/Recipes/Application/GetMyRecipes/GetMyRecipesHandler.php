<?php

declare(strict_types=1);

namespace App\Recipes\Application\GetMyRecipes;

use App\Recipes\Application\RecipeNameOrder;
use App\Recipes\Application\RecipeUserDirectory;
use App\Recipes\Application\UserList;
use App\Recipes\Application\UserLists;
use App\Recipes\Domain\Port\RecipeRepository;
use App\Recipes\Domain\ValueObject\ListId;
use App\Shared\Domain\ValueObject\UserId;

final readonly class GetMyRecipesHandler
{
    public function __construct(
        private RecipeRepository $recipes,
        private UserLists $lists,
        private RecipeUserDirectory $users,
    ) {
    }

    public function __invoke(GetMyRecipesQuery $query): MyRecipesView
    {
        $actor = UserId::fromString($query->actorId);
        $actorLists = $this->lists->listsOf($actor);

        $recipes = [];
        foreach ($this->recipes->findByUser($actor) as $recipe) {
            $recipes[$recipe->id()->value()] = $recipe;
        }
        if ([] !== $actorLists) {
            $listIds = array_map(static fn (UserList $list): ListId => ListId::fromString($list->id), $actorLists);
            foreach ($this->recipes->findLinkedToLists($listIds) as $recipe) {
                $recipes[$recipe->id()->value()] ??= $recipe;
            }
        }
        if ([] === $recipes) {
            return new MyRecipesView([], []);
        }

        $owners = [];
        foreach ($recipes as $recipe) {
            $owners[$recipe->ownerId()->value()] = $recipe->ownerId();
        }
        $usernames = $this->users->usernamesOf(array_values($owners));

        $mine = $shared = [];
        foreach ($recipes as $recipe) {
            $summary = new RecipeSummary(
                $recipe->id()->value(),
                $recipe->name()->value(),
                \count($recipe->ingredients()),
                $usernames[$recipe->ownerId()->value()] ?? '',
                array_values(array_filter($actorLists, static fn (UserList $list): bool => $recipe->isLinkedTo(ListId::fromString($list->id)))),
            );
            if ($recipe->isOwnedBy($actor)) {
                $mine[] = $summary;
            } else {
                $shared[] = $summary;
            }
        }

        return new MyRecipesView(self::sorted($mine), self::sorted($shared));
    }

    /**
     * @param list<RecipeSummary> $summaries
     *
     * @return list<RecipeSummary>
     */
    private static function sorted(array $summaries): array
    {
        usort($summaries, static fn (RecipeSummary $a, RecipeSummary $b): int => RecipeNameOrder::compare($a->name, $a->id, $b->name, $b->id));

        return $summaries;
    }
}
