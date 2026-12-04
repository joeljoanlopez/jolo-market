<?php

declare(strict_types=1);

namespace App\ShoppingList\Domain\Model;

use App\ShoppingList\Domain\ValueObject\ItemSection;
use App\ShoppingList\Domain\ValueObject\ListItemId;
use App\ShoppingList\Domain\ValueObject\ProductId;
use App\ShoppingList\Domain\ValueObject\Quantity;

/**
 * An entity inside the ShoppingList aggregate; only the list changes it. Its position is its
 * place in the list. The quantity is always positive (Quantity). Its section is the one a member
 * chose (PD-92), or null to follow its catalog section, or "other" for free text.
 *
 * Changes state the intent (PD-43): checking sets checked, it never toggles. Each change says
 * whether it changed anything, so the list only moves its version on a real change.
 */
final class ListItem
{
    private function __construct(
        private readonly ListItemId $id,
        private readonly ItemContent $content,
        private Quantity $quantity,
        private bool $checked,
        private ?ItemSection $section,
    ) {
    }

    public static function add(ListItemId $id, ItemContent $content, Quantity $quantity): self
    {
        return new self($id, $content, $quantity, false, null);
    }

    /**
     * Rebuilds a stored item. Only persistence adapters call it.
     */
    public static function reconstitute(ListItemId $id, ItemContent $content, Quantity $quantity, bool $checked, ?ItemSection $section): self
    {
        return new self($id, $content, $quantity, $checked, $section);
    }

    public function id(): ListItemId
    {
        return $this->id;
    }

    public function content(): ItemContent
    {
        return $this->content;
    }

    public function quantity(): Quantity
    {
        return $this->quantity;
    }

    public function isChecked(): bool
    {
        return $this->checked;
    }

    public function section(): ?ItemSection
    {
        return $this->section;
    }

    /**
     * The same product, or free text equal ignoring case (both are already trimmed).
     */
    public function holds(ItemContent $content): bool
    {
        if ($content instanceof ProductItem) {
            return $this->holdsProduct($content->productId);
        }

        return $content instanceof FreeTextItem
            && $this->content instanceof FreeTextItem
            && mb_strtolower($this->content->text->value()) === mb_strtolower($content->text->value());
    }

    public function holdsProduct(ProductId $productId): bool
    {
        return $this->content instanceof ProductItem && $this->content->productId->equals($productId);
    }

    /**
     * @internal only ShoppingList calls the changing methods
     */
    public function changeQuantity(Quantity $quantity): bool
    {
        if ($this->quantity->equals($quantity)) {
            return false;
        }
        $this->quantity = $quantity;

        return true;
    }

    /**
     * @internal
     */
    public function setChecked(bool $checked): bool
    {
        if ($this->checked === $checked) {
            return false;
        }
        $this->checked = $checked;

        return true;
    }

    /**
     * @internal
     */
    public function changeSection(?ItemSection $section): bool
    {
        if ($this->section === $section) {
            return false;
        }
        $this->section = $section;

        return true;
    }
}
