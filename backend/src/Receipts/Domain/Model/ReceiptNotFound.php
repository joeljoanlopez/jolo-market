<?php

declare(strict_types=1);

namespace App\Receipts\Domain\Model;

use App\Shared\Domain\Exception\NotFound;

/**
 * Also thrown to anyone who may not see the receipt, and for owner-only actions by anyone else, so ids reveal nothing (PD-15, PD-184).
 */
final class ReceiptNotFound extends NotFound
{
    public static function withId(string $id): self
    {
        return new self(\sprintf('Receipt "%s" was not found.', $id));
    }

    /**
     * An unknown, malformed or regenerated link (PD-182). The token is a secret, so it is not named.
     */
    public static function byLink(): self
    {
        return new self('The receipt link is not valid.');
    }
}
