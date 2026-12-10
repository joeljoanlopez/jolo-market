<?php

declare(strict_types=1);

namespace App\Receipts\Domain\Model;

use App\Shared\Domain\Exception\Conflict;

final class OwnerCannotLeaveReceipt extends Conflict
{
    public static function create(): self
    {
        return new self('The owner cannot stop following their own receipt; they can delete it.');
    }
}
