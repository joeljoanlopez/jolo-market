<?php

declare(strict_types=1);

namespace App\Recipes\Domain\Model;

use App\Recipes\Domain\ValueObject\IngredientId;
use App\Recipes\Domain\ValueObject\IngredientQuantity;
use App\Recipes\Domain\ValueObject\ProductId;

/**
 * An entity inside the Recipe aggregate; only the recipe changes it. Changes say whether they
 * changed anything, so the recipe only moves its version on a real change.
 */
final class Ingredient
{
    private function __construct(
        private readonly IngredientId $id,
        private readonly IngredientContent $content,
        private IngredientQuantity $quantity,
    ) {
    }

    public static function of(IngredientId $id, IngredientContent $content, IngredientQuantity $quantity): self
    {
        return new self($id, $content, $quantity);
    }

    public function id(): IngredientId
    {
        return $this->id;
    }

    public function content(): IngredientContent
    {
        return $this->content;
    }

    public function quantity(): IngredientQuantity
    {
        return $this->quantity;
    }

    public function holdsProduct(ProductId $productId): bool
    {
        return $this->content instanceof ProductIngredient && $this->content->productId->equals($productId);
    }

    /**
     * @internal only Recipe calls it
     */
    public function changeQuantity(IngredientQuantity $quantity): bool
    {
        if ($this->quantity->equals($quantity)) {
            return false;
        }
        $this->quantity = $quantity;

        return true;
    }
}
