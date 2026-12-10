<?php

declare(strict_types=1);

namespace App\Receipts\Domain\Model;

use App\Shared\Domain\Exception\Conflict;

/**
 * Only someone who follows the receipt by link can stop following it; a member who reaches it only
 * through a list cannot (PD-183).
 */
final class NotAReceiptRecipient extends Conflict
{
    public static function withId(string $userId): self
    {
        return new self(\sprintf('User "%s" does not follow this receipt by link.', $userId));
    }
}
