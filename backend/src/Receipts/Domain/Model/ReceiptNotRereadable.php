<?php

declare(strict_types=1);

namespace App\Receipts\Domain\Model;

use App\Shared\Domain\Exception\Conflict;

/**
 * PD-234: only a draft is read again; a confirmed receipt never is.
 */
final class ReceiptNotRereadable extends Conflict
{
    public static function confirmed(string $id): self
    {
        return new self(\sprintf('Receipt "%s" is confirmed, so it is not read again.', $id));
    }
}
