<?php

declare(strict_types=1);

namespace App\Recipes\Application\EditIngredients;

use App\Recipes\Application\RecipeAccess;
use App\Recipes\Application\RecipeProductCatalog;
use App\Recipes\Application\RecipeUpdater;
use App\Recipes\Domain\Model\Recipe;
use App\Recipes\Domain\ValueObject\IngredientId;
use App\Recipes\Domain\ValueObject\IngredientQuantity;
use App\Recipes\Domain\ValueObject\IngredientText;
use App\Recipes\Domain\ValueObject\ProductId;
use App\Shared\Domain\Clock;
use App\Shared\Domain\IdGenerator;
use App\Shared\Domain\ValueObject\InvalidUuid;
use App\Shared\Domain\ValueObject\UserId;

/**
 * Adds a free-text or product ingredient at the end of the recipe (PD-133). A product already in
 * the recipe gets the quantity added instead.
 */
final readonly class AddIngredientHandler
{
    public function __construct(
        private RecipeUpdater $updater,
        private RecipeAccess $access,
        private RecipeProductCatalog $catalog,
        private IdGenerator $ids,
        private Clock $clock,
    ) {
    }

    /**
     * @return string the id of the new ingredient, or of the one the quantity was added to
     */
    public function __invoke(AddIngredientCommand $command): string
    {
        $actor = UserId::fromString($command->actorId);
        $quantity = null === $command->quantity ? IngredientQuantity::default() : IngredientQuantity::of($command->quantity);
        // Generated once, so a retry adds the same ingredient (PD-43).
        $ingredientId = IngredientId::fromString($this->ids->generate()->value());

        if (AddIngredientCommand::TEXT === $command->type) {
            $text = IngredientText::fromString($command->text ?? '');

            return $this->updater->update($command->recipeId, function (Recipe $recipe) use ($actor, $ingredientId, $text, $quantity): string {
                $this->access->assertCanSee($recipe, $actor);
                $recipe->addFreeTextIngredient($ingredientId, $text, $quantity, $this->clock->now());

                return $ingredientId->value();
            });
        }

        if (AddIngredientCommand::PRODUCT === $command->type) {
            return $this->updater->update($command->recipeId, function (Recipe $recipe) use ($actor, $ingredientId, $command, $quantity): string {
                $this->access->assertCanSee($recipe, $actor);

                return $recipe->addProductIngredient($ingredientId, $this->availableProduct($command->productId), $quantity, $this->clock->now())->value();
            });
        }

        throw InvalidIngredientType::create();
    }

    private function availableProduct(?string $productId): ProductId
    {
        try {
            $id = ProductId::fromString($productId ?? '');
        } catch (InvalidUuid) {
            throw ProductNotAvailable::withId($productId);
        }

        $product = $this->catalog->findByIds([$id])[$id->value()] ?? null;
        if (null === $product || !$product->available) {
            throw ProductNotAvailable::withId($productId);
        }

        return $id;
    }
}
