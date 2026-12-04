<?php

declare(strict_types=1);

namespace App\Recipes\Domain\ValueObject;

use App\Shared\Domain\ValueObject\Uuid;

/**
 * Identifier of a Catalog product an ingredient stands for. Its name, price and availability are always read fresh from the catalog (PD-22).
 */
final readonly class ProductId
{
    private function __construct(private Uuid $uuid)
    {
    }

    public static function fromString(string $value): self
    {
        return new self(Uuid::fromString($value));
    }

    public function value(): string
    {
        return $this->uuid->value();
    }

    public function equals(self $other): bool
    {
        return $this->uuid->equals($other->uuid);
    }
}
