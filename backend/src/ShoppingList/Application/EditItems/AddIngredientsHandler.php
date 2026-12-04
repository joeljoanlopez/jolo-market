<?php

declare(strict_types=1);

namespace App\ShoppingList\Application\EditItems;

use App\Shared\Domain\Clock;
use App\Shared\Domain\IdGenerator;
use App\Shared\Domain\ValueObject\InvalidUuid;
use App\Shared\Domain\ValueObject\UserId;
use App\ShoppingList\Application\ListUpdater;
use App\ShoppingList\Application\ProductCatalog;
use App\ShoppingList\Domain\Model\FreeTextItem;
use App\ShoppingList\Domain\Model\ItemContent;
use App\ShoppingList\Domain\Model\ProductItem;
use App\ShoppingList\Domain\Model\ShoppingList;
use App\ShoppingList\Domain\Model\ShoppingListNotFound;
use App\ShoppingList\Domain\ValueObject\ItemText;
use App\ShoppingList\Domain\ValueObject\ListItemId;
use App\ShoppingList\Domain\ValueObject\ProductId;
use App\ShoppingList\Domain\ValueObject\Quantity;

/**
 * Query API for the Recipes context (E18.5): copies the ingredients of a recipe to a list in one
 * saved change (PD-135). An ingredient is skipped when the list already has an equal unchecked
 * item, or when it is a product the catalog does not offer now (PD-22). A repeated product is not
 * merged into the existing quantity, unlike adding one by hand (PD-45).
 */
final readonly class AddIngredientsHandler
{
    public function __construct(
        private ListUpdater $updater,
        private ProductCatalog $catalog,
        private IdGenerator $ids,
        private Clock $clock,
    ) {
    }

    /**
     * @throws ShoppingListNotFound when the list is unknown or the actor is neither owner nor member
     */
    public function __invoke(AddIngredientsCommand $command): AddIngredientsResult
    {
        $actor = UserId::fromString($command->actorId);
        $available = $this->availableProducts($command->ingredients);

        $toAdd = [];
        $unavailable = 0;
        foreach ($command->ingredients as $ingredient) {
            $content = $this->contentOf($ingredient, $available);
            if (null === $content) {
                ++$unavailable;
                continue;
            }
            // Generated once, so a retry adds the same items (PD-43).
            $toAdd[] = [ListItemId::fromString($this->ids->generate()->value()), $content, Quantity::of($ingredient->quantity)];
        }

        return $this->updater->update($command->listId, function (ShoppingList $list) use ($actor, $toAdd, $unavailable): AddIngredientsResult {
            if (!$list->canBeAccessedBy($actor)) {
                throw ShoppingListNotFound::withId($list->id()->value());
            }

            $added = 0;
            foreach ($toAdd as [$itemId, $content, $quantity]) {
                if ($list->holdsUnchecked($content)) {
                    continue;
                }
                $this->add($list, $actor, $itemId, $content, $quantity);
                ++$added;
            }

            return new AddIngredientsResult($added, \count($toAdd) - $added, $unavailable);
        });
    }

    private function add(ShoppingList $list, UserId $actor, ListItemId $itemId, ItemContent $content, Quantity $quantity): void
    {
        $now = $this->clock->now();
        if ($content instanceof ProductItem) {
            $list->addProductItem($actor, $itemId, $content->productId, $quantity, $now);
        } elseif ($content instanceof FreeTextItem) {
            $list->addFreeTextItem($actor, $itemId, $content->text, $quantity, $now);
        }
    }

    /**
     * @param array<string, ProductId> $available
     */
    private function contentOf(IngredientToAdd $ingredient, array $available): ?ItemContent
    {
        if (null !== $ingredient->productId) {
            $productId = $available[$ingredient->productId] ?? null;

            return null === $productId ? null : new ProductItem($productId);
        }

        return new FreeTextItem(ItemText::fromString($ingredient->text ?? ''));
    }

    /**
     * @param list<IngredientToAdd> $ingredients
     *
     * @return array<string, ProductId> the products the catalog offers now, by the id as given
     */
    private function availableProducts(array $ingredients): array
    {
        $ids = [];
        foreach ($ingredients as $ingredient) {
            if (null === $ingredient->productId) {
                continue;
            }
            try {
                $ids[$ingredient->productId] = ProductId::fromString($ingredient->productId);
            } catch (InvalidUuid) {
                // A malformed id is a product the catalog does not offer.
            }
        }
        if ([] === $ids) {
            return [];
        }

        $products = $this->catalog->findByIds(array_values($ids));

        return array_filter($ids, static fn (ProductId $id): bool => ($products[$id->value()] ?? null)->available ?? false);
    }
}
