<?php

declare(strict_types=1);

namespace App\Recipes\Domain\Model;

use App\Shared\Domain\ValueObject\UserId;

/**
 * A user who follows the recipe through its link (PD-136). The owner is never a recipient.
 */
final readonly class Recipient
{
    public function __construct(
        public UserId $userId,
        public \DateTimeImmutable $joinedAt,
    ) {
    }
}
