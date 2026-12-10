<?php

declare(strict_types=1);

namespace App\Receipts\Domain\Port;

use App\Receipts\Domain\ValueObject\ShareToken;

/**
 * Source of new share tokens: at least 128 random bits, URL-safe (PD-2, PD-182).
 */
interface ShareTokenGenerator
{
    public function generate(): ShareToken;
}
