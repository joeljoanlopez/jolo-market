<?php

declare(strict_types=1);

namespace App\Recipes\Application\GetRecipe;

use App\Recipes\Application\RecipeAccess;
use App\Recipes\Application\RecipeProduct;
use App\Recipes\Application\RecipeProductCatalog;
use App\Recipes\Application\RecipeRole;
use App\Recipes\Application\RecipeUpdater;
use App\Recipes\Application\RecipeUserDirectory;
use App\Recipes\Domain\Model\FreeTextIngredient;
use App\Recipes\Domain\Model\Ingredient;
use App\Recipes\Domain\Model\ProductIngredient;
use App\Recipes\Domain\Model\Recipe;
use App\Recipes\Domain\Model\Recipient;
use App\Recipes\Domain\ValueObject\ProductId;
use App\Shared\Domain\ValueObject\UserId;

/**
 * One recipe for its owner, a recipient or a member of a linked list (PD-137, PD-139), with its
 * products read fresh from the catalog (PD-22).
 */
final readonly class GetRecipeHandler
{
    public function __construct(
        private RecipeUpdater $updater,
        private RecipeAccess $access,
        private RecipeProductCatalog $catalog,
        private RecipeUserDirectory $users,
    ) {
    }

    public function __invoke(GetRecipeQuery $query): RecipeView
    {
        $actor = UserId::fromString($query->actorId);
        $recipe = $this->updater->load($query->recipeId);
        $role = $this->access->assertCanSee($recipe, $actor);
        $isOwner = RecipeRole::Owner === $role;

        $userIds = [$recipe->ownerId()];
        if ($isOwner) {
            foreach ($recipe->recipients() as $recipient) {
                $userIds[] = $recipient->userId;
            }
        }
        $usernames = $this->users->usernamesOf($userIds);
        $user = static fn (UserId $id): RecipeUserView => new RecipeUserView($id->value(), $usernames[$id->value()] ?? '');

        return new RecipeView(
            $recipe->id()->value(),
            $recipe->name()->value(),
            $role->value,
            $recipe->version(),
            $user($recipe->ownerId()),
            $this->ingredientsOf($recipe),
            $isOwner ? $recipe->shareToken()->value() : null,
            $isOwner ? array_map(static fn (Recipient $recipient): RecipeUserView => $user($recipient->userId), $recipe->recipients()) : [],
            $isOwner ? $this->access->listsThrough($recipe, $actor) : [],
        );
    }

    /**
     * @return list<IngredientView>
     */
    private function ingredientsOf(Recipe $recipe): array
    {
        $productIds = [];
        foreach ($recipe->ingredients() as $ingredient) {
            $content = $ingredient->content();
            if ($content instanceof ProductIngredient) {
                $productIds[] = $content->productId;
            }
        }
        $products = [] === $productIds ? [] : $this->catalog->findByIds($productIds);

        return array_map(static function (Ingredient $ingredient) use ($products): IngredientView {
            $content = $ingredient->content();
            if ($content instanceof ProductIngredient) {
                return new IngredientView($ingredient->id()->value(), $ingredient->quantity()->value(), IngredientView::PRODUCT, null, self::productView($content->productId, $products[$content->productId->value()] ?? null));
            }

            return new IngredientView($ingredient->id()->value(), $ingredient->quantity()->value(), IngredientView::TEXT, $content instanceof FreeTextIngredient ? $content->text->value() : null, null);
        }, $recipe->ingredients());
    }

    private static function productView(ProductId $id, ?RecipeProduct $product): IngredientProductView
    {
        if (null === $product) {
            return new IngredientProductView($id->value(), null, null, null, null, null, null, false);
        }

        return new IngredientProductView($id->value(), $product->name, $product->brand, $product->supermarketId, $product->supermarketName, $product->priceCents, $product->imageUrl, $product->available);
    }
}
