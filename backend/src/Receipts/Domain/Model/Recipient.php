<?php

declare(strict_types=1);

namespace App\Receipts\Domain\Model;

use App\Shared\Domain\ValueObject\UserId;

/**
 * A user who follows the receipt through its link (PD-182). The owner is never a recipient.
 */
final readonly class Recipient
{
    public function __construct(
        public UserId $userId,
        public \DateTimeImmutable $joinedAt,
    ) {
    }
}
