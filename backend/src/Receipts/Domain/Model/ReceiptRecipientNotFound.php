<?php

declare(strict_types=1);

namespace App\Receipts\Domain\Model;

use App\Shared\Domain\Exception\NotFound;

final class ReceiptRecipientNotFound extends NotFound
{
    public static function withId(string $userId): self
    {
        return new self(\sprintf('User "%s" does not follow this receipt.', $userId));
    }
}
