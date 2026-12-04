<?php

declare(strict_types=1);

namespace App\Tests\Support\Recipes;

use App\Recipes\Application\AddedToList;
use App\Recipes\Application\ListItems;
use App\Recipes\Application\RecipeListNotFound;
use App\Recipes\Application\UserList;
use App\Recipes\Application\UserLists;
use App\Recipes\Domain\Model\FreeTextIngredient;
use App\Recipes\Domain\Model\Ingredient;
use App\Recipes\Domain\Model\ProductIngredient;
use App\Recipes\Domain\ValueObject\ListId;
use App\Shared\Domain\ValueObject\UserId;

/**
 * Lists with their users and unchecked items, standing for the ShoppingList context. Adding
 * ingredients follows PD-135: an equal unchecked item or an unavailable product is skipped.
 */
final class InMemoryShoppingLists implements UserLists, ListItems
{
    /** @var array<string, array{name: string, users: list<string>, items: list<string>}> */
    private array $lists = [];

    /** @var list<string> */
    private array $unavailableProducts = [];

    public function add(string $listId, string $name, string ...$users): void
    {
        $this->lists[$listId] = ['name' => $name, 'users' => array_values($users), 'items' => []];
    }

    public function join(string $listId, string $userId): void
    {
        $this->lists[$listId]['users'][] = $userId;
    }

    public function leave(string $listId, string $userId): void
    {
        $this->lists[$listId]['users'] = array_values(array_diff($this->lists[$listId]['users'], [$userId]));
    }

    public function markUnavailable(string $productId): void
    {
        $this->unavailableProducts[] = $productId;
    }

    /**
     * @return list<string> "text:<lowercase text>" or "product:<id>", in the order added
     */
    public function itemsOf(string $listId): array
    {
        return $this->lists[$listId]['items'];
    }

    public function listsOf(UserId $userId): array
    {
        $found = [];
        foreach ($this->lists as $id => $list) {
            if (\in_array($userId->value(), $list['users'], true)) {
                $found[] = new UserList($id, $list['name']);
            }
        }

        return $found;
    }

    public function canAccess(UserId $userId, ListId $listId): bool
    {
        return \in_array($userId->value(), $this->lists[$listId->value()]['users'] ?? [], true);
    }

    public function addIngredients(UserId $actorId, ListId $listId, array $ingredients): AddedToList
    {
        if (!$this->canAccess($actorId, $listId)) {
            throw RecipeListNotFound::withId($listId->value());
        }

        $added = $alreadyInList = $unavailable = 0;
        foreach ($ingredients as $ingredient) {
            $key = self::keyOf($ingredient);
            if (null === $key) {
                ++$unavailable;
            } elseif (\in_array($key, $this->lists[$listId->value()]['items'], true)) {
                ++$alreadyInList;
            } else {
                $this->lists[$listId->value()]['items'][] = $key;
                ++$added;
            }
        }

        return new AddedToList($added, $alreadyInList, $unavailable);
    }

    private function keyOf(Ingredient $ingredient): ?string
    {
        $content = $ingredient->content();
        if ($content instanceof ProductIngredient) {
            return \in_array($content->productId->value(), $this->unavailableProducts, true) ? null : 'product:'.$content->productId->value();
        }

        return $content instanceof FreeTextIngredient ? 'text:'.mb_strtolower($content->text->value()) : null;
    }
}
